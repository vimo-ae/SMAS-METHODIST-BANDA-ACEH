<?php

namespace App\Http\Controllers\Siswa;

use App\Http\Controllers\Controller;
use App\Models\Exam;
use App\Models\ExamAnswer;
use App\Models\ExamSession;
use App\Models\ExamViolation;
use App\Services\ExamGrader;
use App\Services\ExamTokenService;
use Illuminate\Support\Facades\Cache;
use App\Support\AnnouncementContentSanitizer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ExamController extends Controller
{
    private const FOCUS_VIOLATION_TYPES = ['tab_switch', 'window_blur', 'fullscreen_exit'];
    private const FOCUS_VIOLATION_COOLDOWN_SECONDS = 15;
    private const EXAM_TOKEN_MAX_ATTEMPTS = 5;
    private const EXAM_TOKEN_ATTEMPT_WINDOW_MINUTES = 15;
    private const EXAM_TOKEN_LOCKOUT_SECONDS = 30;

    /** Pastikan siswa berhak mengikuti ujian ini (kelas sudah di-join & ujian terbit). */
    private function authorizeExam(Request $request, Exam $exam)
    {
        $student = $request->user()->student;
        abort_unless($exam->is_published, 404);
        abort_unless(
            $student->activeJoinedClasses()->where('class_subject_teacher.cst_id', $exam->cst_id)->exists(),
            403, 'Bergabunglah ke kelas mata pelajaran ini terlebih dahulu.'
        );

        return $student;
    }

    private function closeIfExpired(?ExamSession $session): ?ExamSession
    {
        if ($session && $session->status === 'berlangsung' && now()->gte($session->deadline())) {
            $session = app(ExamGrader::class)->gradeSession($session, 'mysql_siswa');
        }

        return $session;
    }

    public function index(Request $request)
    {
        $student = $request->user()->student;
        $cstIds = $student->activeJoinedClasses()->pluck('class_subject_teacher.cst_id');

        $exams = Exam::with('classSubjectTeacher.subject')->withCount('questions')
            ->whereIn('cst_id', $cstIds)
            ->where('is_published', true)
            ->when($request->filled('cst'), fn ($q) => $q->where('cst_id', $request->cst))
            ->orderBy('start_time')
            ->get();

        $sessions = $student->examSessions()->get()->keyBy('exam_id');
        $sessions->each(fn ($s) => $this->closeIfExpired($s));
        $sessions = $student->examSessions()->get()->keyBy('exam_id');

        return view('siswa.exams.index', compact('exams', 'sessions'));
    }

    public function show(Request $request, Exam $exam)
    {
        $student = $this->authorizeExam($request, $exam);
        $exam->load('classSubjectTeacher.subject');
        $session = $this->closeIfExpired(ExamSession::where(['exam_id' => $exam->exam_id, 'student_id' => $student->nis])->first());
        $exam->loadCount('questions');

        $examToken = null;
        if (
            config('exam.token_enabled')
            && $exam->isOpen()
            && (! $session || $session->retake_token_required)
        ) {
            try {
                $examToken = app(ExamTokenService::class)->activeToken($exam);
            } catch (\DomainException) {
                $examToken = null;
            }
        }

        return view('siswa.exams.show', compact('exam', 'session', 'examToken'));
    }

    public function start(Request $request, Exam $exam, ExamTokenService $examTokens)
    {
        $student = $this->authorizeExam($request, $exam);
        abort_unless($exam->isOpen(), 403, 'Ujian belum dibuka atau sudah ditutup.');

        if ($exam->questions()->count() === 0) {
            return back()->with('error', 'Soal belum tersedia.');
        }
        $session = ExamSession::where(['exam_id' => $exam->exam_id, 'student_id' => $student->nis])->first();
        $requiresRetakeToken = (bool) ($session?->retake_token_required);
        if ($session && ! $requiresRetakeToken) {
            return redirect()->route('siswa.exams.take', $exam);
        }

        if (config('exam.token_enabled')) {
            $submittedToken = strtoupper(trim((string) $request->validate([
                'exam_token' => 'required|string|max:10',
            ])['exam_token']));

            $attemptKey = 'exam-token-attempt:' . $exam->exam_id . ':' . $student->nis;
            $lockKey = $attemptKey . ':lock';
            $lockoutMessage = 'Terlalu banyak percobaan salah. Coba lagi '
                . self::EXAM_TOKEN_LOCKOUT_SECONDS . ' detik kemudian.';

            if (Cache::has($lockKey)) {
                return back()->withErrors([
                    'exam_token' => $lockoutMessage,
                ]);
            }

            $attempts = (int) Cache::get($attemptKey, 0);

            if (! $examTokens->validate($exam, $submittedToken)) {
                $attempts++;
                if ($attempts >= self::EXAM_TOKEN_MAX_ATTEMPTS) {
                    Cache::forget($attemptKey);
                    Cache::put($lockKey, true, now()->addSeconds(self::EXAM_TOKEN_LOCKOUT_SECONDS));

                    return back()->withErrors([
                        'exam_token' => $lockoutMessage,
                    ]);
                }

                Cache::put(
                    $attemptKey,
                    $attempts,
                    now()->addMinutes(self::EXAM_TOKEN_ATTEMPT_WINDOW_MINUTES)
                );

                return back()->withErrors([
                    'exam_token' => 'Token ujian salah atau sudah kedaluwarsa.',
                ]);
            }

            Cache::forget($attemptKey);
        }

        if ($requiresRetakeToken) {
            DB::transaction(function () use ($exam, $student) {
                $lockedSession = ExamSession::where([
                    'exam_id' => $exam->exam_id,
                    'student_id' => $student->nis,
                ])->lockForUpdate()->firstOrFail();

                abort_unless(
                    $lockedSession->status === 'keluar' && $lockedSession->retake_token_required,
                    409,
                    'Sesi ujian ulang sudah berubah. Muat ulang halaman.'
                );

                $lockedSession->update([
                    'status' => 'berlangsung',
                    'started_at' => now(),
                    'finished_at' => null,
                    'left_at' => null,
                    'token' => Str::random(40),
                    'retake_token_required' => false,
                ]);
            });
        } else {
            DB::transaction(function () use ($exam, $student) {
                $exists = ExamSession::where([
                    'exam_id' => $exam->exam_id,
                    'student_id' => $student->nis,
                ])->exists();

                abort_if($exists, 409, 'Sesi ujian sudah ada.');

                ExamSession::create([
                    'exam_id' => $exam->exam_id,
                    'student_id' => $student->nis,
                    'started_at' => now(),
                    'status' => 'berlangsung',
                ]);
            });
        }

        return redirect()->route('siswa.exams.take', $exam);
    }

    public function take(
        Request $request,
        Exam $exam,
        AnnouncementContentSanitizer $sanitizer
    )
    {
        $student = $this->authorizeExam($request, $exam);
        $session = ExamSession::where(['exam_id' => $exam->exam_id, 'student_id' => $student->nis])->first();
        abort_unless($session, 403, 'Mulai ujian terlebih dahulu.');
        if ($session->retake_token_required) {
            return redirect()
                ->route('siswa.exams.show', $exam)
                ->with('info', 'Masukkan token ujian untuk memulai ujian ulang.');
        }
        $session = $this->closeIfExpired($session);
        $currentViolationCount = $session->violations()
            ->where('exam_violation_id', '>', $session->violation_start_id ?? 0)
            ->count();

        if (
            $session->status === 'berlangsung'
            && $currentViolationCount >= config('school.exam.max_violations')
        ) {
            $session = app(ExamGrader::class)->gradeSession($session, 'mysql_siswa');
        }

        if ($session->status !== 'berlangsung') {
            return redirect()->route('siswa.exams.show', $exam)->with('error', 'Ujian sudah berakhir.');
        }

        // Kunci jawaban TIDAK dikirim ke browser
        $questions = $exam->questions()->get()->map(fn ($q) => [
            'id' => $q->exam_question_id, 'type' => $q->question_type,
            'text' => $sanitizer->sanitizeExamQuestion((string) $q->question_text),
            'options' => $q->options, 'weight' => $q->score_weight,
            'image' => $q->image_path ? asset('storage/'.$q->image_path) : null,
        ])->values();
        $saved = ExamAnswer::where(['exam_id' => $exam->exam_id, 'students_id' => $student->nis])->get()
            ->mapWithKeys(fn ($a) => [$a->question_id => ['answer' => $a->answer, 'file' => (bool) $a->answer_file]]);
        return view('siswa.exams.take', [
            'exam' => $exam->load('classSubjectTeacher.subject'), 'session' => $session,
            'token' => $session->token,
            'questions' => $questions, 'saved' => $saved,
            'remaining' => max(0, now()->diffInSeconds($session->deadline(), false)),
            'maxViolations' => config('school.exam.max_violations'),
            'currentViolationCount' => $currentViolationCount,
        ]);
    }

    private function runningSession(Request $request, Exam $exam): ExamSession
    {
        $student = $this->authorizeExam($request, $exam);
        $session = ExamSession::where(['exam_id' => $exam->exam_id, 'student_id' => $student->nis])->firstOrFail();

        $token = (string) ($request->input('token') ?? $request->header('X-Exam-Token'));
        abort_unless(hash_equals($session->token, $token), 403, 'Token ujian tidak valid.');
        abort_unless($session->isRunning(), 403, 'Waktu ujian telah habis.');

        return $session;
    }

    public function answer(Request $request, Exam $exam, ExamGrader $grader)
    {
        $session = $this->runningSession($request, $exam);
        $v = $request->validate(['question_id' => 'required|integer', 'answer' => 'nullable']);
        $q = $exam->questions()->findOrFail($v['question_id']);
        abort_if($q->isEssay(), 422);
        [$score, $isCorrect] = $grader->gradeQuestion($q, $v['answer'] ?? null);

        ExamAnswer::updateOrCreate(
            ['exam_id' => $exam->exam_id, 'students_id' => $session->student_id, 'question_id' => $q->exam_question_id],
            [
                'answer' => $v['answer'] ?? null,
                'score' => $score,
                'is_correct' => $isCorrect,
                'graded_by' => null,
                'graded_at' => null,
            ]
        );

        return response()->json(['ok' => true]);
    }

    /** Simpan jawaban esai berupa teks yang diketik siswa. */
    public function essay(Request $request, Exam $exam, int $question)
    {
        $session = $this->runningSession($request, $exam);
        $q = $exam->questions()->where('question_type', 'esai')->findOrFail($question);
        $v = $request->validate(['answer' => 'nullable|string|max:20000']);

        ExamAnswer::updateOrCreate(
            ['exam_id' => $exam->exam_id, 'students_id' => $session->student_id, 'question_id' => $q->exam_question_id],
            [
                'answer' => $v['answer'] ?? '',
                'answer_file' => null,
                'score' => null,
                'is_correct' => null,
                'graded_by' => null,
                'graded_at' => null,
            ]
        );

        return response()->json(['ok' => true]);
    }

    public function violation(Request $request, Exam $exam)
    {
        $session = $this->runningSession($request, $exam);
        $v = $request->validate(['type' => 'required|in:tab_switch,window_blur,fullscreen_exit,copy_paste', 'detail' => 'nullable|string|max:200']);
        $connection = $session->getConnection();
        $occurredAt = now();

        $result = $connection->transaction(function () use ($session, $v, $connection, $occurredAt) {
            $lockedSession = ExamSession::on($connection->getName())
                ->where('exam_session_id', $session->exam_session_id)
                ->lockForUpdate()
                ->firstOrFail();
            $violationStartId = $lockedSession->violation_start_id ?? 0;

            if (in_array($v['type'], self::FOCUS_VIOLATION_TYPES, true)) {
                $recentFocusViolation = $lockedSession->violations()
                    ->where('exam_violation_id', '>', $violationStartId)
                    ->whereIn('type', self::FOCUS_VIOLATION_TYPES)
                    ->where('occurred_at', '>', $occurredAt->copy()->subSeconds(self::FOCUS_VIOLATION_COOLDOWN_SECONDS))
                    ->exists();

                if ($recentFocusViolation) {
                    return [
                        'recorded' => false,
                        'count' => $lockedSession->violations()
                            ->where('exam_violation_id', '>', $violationStartId)
                            ->count(),
                    ];
                }
            }

            ExamViolation::on($connection->getName())->create([
                'exam_session_id' => $lockedSession->exam_session_id,
                'students_id' => $lockedSession->student_id,
                'type' => $v['type'],
                'detail' => $v['detail'] ?? null,
                'occurred_at' => $occurredAt,
            ]);

            return [
                'recorded' => true,
                'count' => $lockedSession->violations()
                    ->where('exam_violation_id', '>', $violationStartId)
                    ->count(),
            ];
        });

        $max = config('school.exam.max_violations');
        $finished = $result['recorded'] && $result['count'] >= $max;
        if ($finished) {
            app(ExamGrader::class)->gradeSession($session, 'mysql_siswa');
        }

        return response()->json([
            'recorded' => $result['recorded'],
            'count' => $result['count'],
            'max' => $max,
            'finished' => $finished,
        ]);
    }

    /** Catat waktu siswa keluar dari halaman ujian (status tetap berlangsung). */
    public function leave(Request $request, Exam $exam)
    {
        $session = $this->runningSession($request, $exam);
        $session->update(['left_at' => now()]);

        return response()->json(['ok' => true]);
    }

    private function hasIncompleteAnswers(Exam $exam, ExamSession $session): bool
    {
        $answers = ExamAnswer::where([
            'exam_id' => $exam->exam_id,
            'students_id' => $session->student_id,
        ])->get()->keyBy('question_id');

        foreach ($exam->questions as $question) {
            $row = $answers->get($question->exam_question_id);
            if (! $row || $row->answer === null || trim((string) $row->answer) === '') {
                return true;
            }

            if ($question->question_type === 'esai') {
                continue;
            }

            $answer = json_decode((string) $row->answer, true);
            if ($question->question_type === 'pilihan_ganda') {
                continue;
            }

            if ($question->question_type === 'pilihan_ganda_kompleks') {
                if (! is_array($answer) || $answer === []) {
                    return true;
                }

                continue;
            }

            if ($question->question_type === 'benar_salah') {
                $statementCount = count((array) $question->options);
                if (
                    ! is_array($answer)
                    || count($answer) !== $statementCount
                    || count(array_filter($answer, 'is_bool')) !== $statementCount
                ) {
                    return true;
                }

                continue;
            }

            if ($question->question_type === 'menjodohkan') {
                $leftItems = $question->options['left'] ?? [];
                if (! is_array($answer) || $leftItems === []) {
                    return true;
                }

                foreach (array_keys($leftItems) as $key) {
                    if (! array_key_exists($key, $answer) || $answer[$key] === '') {
                        return true;
                    }
                }
            }
        }

        return false;
    }

    public function finish(Request $request, Exam $exam)
    {
        $student = $this->authorizeExam($request, $exam);
        $session = ExamSession::where(['exam_id' => $exam->exam_id, 'student_id' => $student->nis])->firstOrFail();
        if ($session->retake_token_required) {
            return redirect()
                ->route('siswa.exams.show', $exam)
                ->with('info', 'Masukkan token ujian untuk memulai ujian ulang.');
        }

        if ($session->status === 'berlangsung') {
            if (! $request->boolean('auto_finish') && $this->hasIncompleteAnswers($exam->load('questions'), $session)) {
                return redirect()
                    ->route('siswa.exams.take', $exam)
                    ->with('error', 'Belum semua soal terjawab. Lengkapi jawaban dan pastikan tersimpan sebelum menyelesaikan ujian.');
            }

            app(ExamGrader::class)->gradeAnswers($session, 'mysql_siswa');
            DB::connection('mysql_siswa')->select('CALL sp_record_exam_grade(?)', [$session->exam_session_id]);
        }

        return redirect()->route('siswa.exams.show', $exam)->with('success', 'Ujian diselesaikan. Jawaban Anda telah dikoreksi otomatis.');
    }
}