<?php

namespace App\Http\Controllers\Guru;

use App\Http\Controllers\Controller;
use App\Models\ClassSubjectTeacher;
use App\Models\Exam;
use App\Models\ExamQuestion;
use App\Models\ExamSession;
use App\Services\Access;
use App\Services\ExamGrader;
use App\Services\ExamTokenService;
use App\Services\ExamWeightApplicator;
use App\Services\QuestionWeightConfiguration;
use Illuminate\Database\Connection;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ExamController extends Controller
{
    private function own(Request $request, Exam $exam): void
    {
        if (!$exam->classSubjectTeacher) {
            abort(404, 'Ujian ini tidak memiliki data pengampu kelas (cst_id kosong). Silakan hapus atau perbaiki data ujian ini.');
        }

        Access::authorizeTeacher($request->user(), $exam->classSubjectTeacher);
    }

    public function index(Request $request)
    {
        $exams = Exam::with('classSubjectTeacher.subject', 'classSubjectTeacher.schoolClass')
            ->withCount('questions', 'sessions')
            ->whereHas('classSubjectTeacher', fn ($q) => $q->where('teacher_id', $request->user()->teacher->nip))
            ->latest()
            ->paginate(6);

        $csts = ClassSubjectTeacher::with('subject', 'schoolClass')
            ->where('teacher_id', $request->user()->teacher->nip)
            ->orderBy('class_id')
            ->get();

        return view('guru.exams.index', compact('exams', 'csts'));
    }

    public function create(Request $request)
    {
        $csts = ClassSubjectTeacher::with('subject', 'schoolClass')
            ->where('teacher_id', $request->user()->teacher->nip)
            ->orderBy('class_id')
            ->get();

        return view('guru.exams.create', compact('csts'));
    }

    public function store(Request $request)
    {
        $v = $request->validate([
            'cst_ids' => 'required|array|min:1',
            'cst_ids.*' => 'required|string|distinct|exists:class_subject_teacher,cst_id',
            'title' => 'required|string|max:150',
            'exam_type' => ['required', Rule::in(['uts', 'uas', 'kuis'])],
            'start_time' => 'required|date',
            'end_time' => 'required|date|after:start_time',
            'duration_minutes' => 'required|integer|min:5|max:300',
            'pass_score' => 'required|numeric|min:0|max:100',
            'instructions' => 'nullable|string',
        ]);

        foreach ($v['cst_ids'] as $cstId) {
            Access::authorizeTeacher(
                $request->user(),
                ClassSubjectTeacher::findOrFail($cstId)
            );
        }

        $cstIds = $v['cst_ids'];
        unset($v['cst_ids']);

        $exams = DB::transaction(function () use ($cstIds, $v, $request) {
            $createdExams = collect();

            foreach ($cstIds as $cstId) {
                $createdExams->push(Exam::create($v + [
                    'cst_id' => $cstId,
                    'shuffle_questions' => $request->boolean('shuffle_questions'),
                    'shuffle_options' => $request->boolean('shuffle_options'),
                    'is_published' => false,
                ]));
            }

            return $createdExams;
        });

        return redirect()
            ->route('guru.exams.show', $exams->first())
            ->with('success', $exams->count() . ' ujian dibuat. Silakan isi soal beserta kunci jawaban pada setiap ujian.');
    }

    public function show(Request $request, Exam $exam)
    {
        $this->own($request, $exam);

        $exam->load(
            'classSubjectTeacher.subject',
            'classSubjectTeacher.schoolClass',
            'questions'
        );
        $subjectName = $exam->classSubjectTeacher?->subject?->name ?? '';
        $subjectWeightBases = QuestionWeightConfiguration::baseWeightsForSubject($subjectName);
        $isExactSubject = QuestionWeightConfiguration::isExactSubject($subjectName);

        $examToken = null;
        if (config('exam.token_enabled')) {
            try {
                $examToken = app(ExamTokenService::class)->activeToken($exam);
            } catch (\DomainException) {
                $examToken = null;
            }
        }

        $sourceExams = Exam::with('classSubjectTeacher.subject', 'classSubjectTeacher.schoolClass')
            ->withCount('questions')
            ->where('exam_id', '!=', $exam->exam_id)
            ->whereHas('classSubjectTeacher', fn ($query) => $query->where('teacher_id', $request->user()->teacher->nip))
            ->whereHas('questions')
            ->latest()
            ->get();

        return view('guru.exams.show', compact(
            'exam',
            'examToken',
            'sourceExams',
            'subjectWeightBases',
            'isExactSubject'
        ));
    }

    public function activeToken(Request $request, Exam $exam, ExamTokenService $examTokens)
    {
        $this->own($request, $exam);

        if (! config('exam.token_enabled')) {
            return response()->json([
                'token' => null,
                'expires_at' => null,
            ]);
        }

        try {
            $token = $examTokens->activeToken($exam);
        } catch (\DomainException) {
            return response()->json([
                'token' => null,
                'expires_at' => null,
            ]);
        }

        return response()->json([
            'token' => $token->plainToken(),
            'expires_at' => $token->expires_at->toIso8601String(),
            'expires_at_display' => $token->expires_at->format('H:i:s'),
        ]);
    }

    public function edit(Request $request, Exam $exam)
    {
        $this->own($request, $exam);

        return view('guru.exams.edit', compact('exam'));
    }

    public function update(Request $request, Exam $exam)
    {
        $this->own($request, $exam);

        $v = $request->validate([
            'title' => 'required|string|max:150',
            'start_time' => 'required|date',
            'end_time' => 'required|date|after:start_time',
            'duration_minutes' => 'required|integer|min:5|max:300',
            'pass_score' => 'required|numeric|min:0|max:100',
            'instructions' => 'nullable|string',
        ]);

        $exam->update($v + [
            'shuffle_questions' => $request->boolean('shuffle_questions'),
            'shuffle_options' => $request->boolean('shuffle_options'),
        ]);

        return redirect()
            ->route('guru.exams.index')
            ->with('success', 'Ujian berhasil diedit.');
    }

    public function destroy(Request $request, Exam $exam)
    {
        $this->own($request, $exam);

        // Hapus file gambar semua soal milik ujian ini
        $imagePaths = DB::connection('mysql_guru')
            ->table('exam_questions')
            ->where('exam_id', $exam->exam_id)
            ->whereNotNull('image_path')
            ->pluck('image_path');

        $exam->delete();

        foreach ($imagePaths as $path) {
            Storage::disk('public')->delete($path);
        }

        return redirect()
            ->route('guru.exams.index')
            ->with('success', 'Ujian dihapus.');
    }

    public function togglePublish(Request $request, Exam $exam)
    {
        $this->own($request, $exam);

        if (!$exam->is_published && !$exam->isComplete()) {
            return back()->with(
                'error',
                'Ujian belum punya soal. Tambahkan soal terlebih dahulu.'
            );
        }

        $exam->update([
            'is_published' => !$exam->is_published
        ]);

        return back()->with(
            'success',
            $exam->is_published
                ? 'Ujian dipublikasikan ke siswa.'
                : 'Ujian ditarik dari siswa.'
        );
    }

    // =========================================================
    // SOAL UJIAN
    // =========================================================

    public function uploadImage(Request $request)
    {
        $request->validate([
            'upload' => 'required|image|mimes:jpg,jpeg,png,webp|max:2048',
        ]);

        $path = $request->file('upload')->store('exam-questions', 'public');

        if ($path === false) {
            throw new \RuntimeException('Gagal menyimpan gambar soal.');
        }

        return response()->json([
            'url' => Storage::disk('public')->url($path),
        ]);
    }

    public function storeQuestion(Request $request, Exam $exam, ExamWeightApplicator $weightApplicator)
    {
        $this->own($request, $exam);
        if ($this->hasRunningSessions($exam)) {
            return back()->with('error', 'Soal dan bobot tidak dapat diubah saat ujian sedang berlangsung.');
        }

        $data = $this->parseQuestion($request);

        if (is_string($data)) {
            return back()->withInput()->with('error', $data);
        }

        $connection = DB::connection('mysql_guru');

        // Buat soal menggunakan Stored Procedure yang sudah ada
        $createdQuestion = $connection->select(
            'CALL sp_create_exam_question(?, ?, ?, ?, ?, ?, ?)',
            [
                $exam->exam_id,
                $request->user()->teacher->nip,
                $data['question_type'],
                $data['question_text'],
                $data['options'] !== null
                    ? json_encode($data['options'], JSON_UNESCAPED_UNICODE)
                    : null,
                $data['correct_answer'] !== null
                    ? json_encode($data['correct_answer'], JSON_UNESCAPED_UNICODE)
                    : null,
                $data['score_weight'],
            ]
        );

        // Simpan gambar jika guru mengunggah gambar
        if ($request->hasFile('image')) {
            $questionId = $createdQuestion[0]->exam_question_id ?? null;

            if (!$questionId) {
                return back()->with(
                    'error',
                    'Soal dibuat, tetapi ID soal tidak ditemukan untuk menyimpan gambar.'
                );
            }

            $imagePath = $request->file('image')->store(
                'exam-questions/' . $exam->exam_id,
                'public'
            );

            $connection->table('exam_questions')
                ->where('exam_question_id', $questionId)
                ->update([
                    'image_path' => $imagePath,
                    'updated_at' => now(),
                ]);
        }

        $weightApplicator->apply((int) $exam->exam_id);

        return back()->with('success', 'Soal berhasil ditambahkan dan bobot ujian disesuaikan otomatis.');
    }

    public function copyQuestions(Request $request, Exam $exam, ExamWeightApplicator $weightApplicator)
    {
        $this->own($request, $exam);
        if ($this->hasRunningSessions($exam)) {
            return back()->with('error', 'Soal dan bobot tidak dapat diubah saat ujian sedang berlangsung.');
        }

        $validated = $request->validate([
            'source_exam_id' => 'required|integer|exists:exams,exam_id',
        ]);

        $sourceExam = Exam::findOrFail($validated['source_exam_id']);
        if ((int) $sourceExam->exam_id === (int) $exam->exam_id) {
            return back()
                ->withErrors(['source_exam_id' => 'Pilih ujian lain sebagai sumber soal.'])
                ->withInput();
        }

        $this->own($request, $sourceExam);

        $connection = DB::connection('mysql_guru');
        $sourceQuestions = $connection->table('exam_questions')
            ->where('exam_id', $sourceExam->exam_id)
            ->orderBy('exam_question_id')
            ->get();

        if ($sourceQuestions->isEmpty()) {
            return back()->with('error', 'Ujian sumber belum memiliki soal untuk disalin.');
        }

        foreach ($sourceQuestions as $question) {
            $createdQuestion = $connection->select(
                'CALL sp_create_exam_question(?, ?, ?, ?, ?, ?, ?)',
                [
                    $exam->exam_id,
                    $request->user()->teacher->nip,
                    $question->question_type,
                    $question->question_text,
                    $question->options,
                    $question->correct_answer,
                    $question->score_weight,
                ]
            );

            $questionId = $createdQuestion[0]->exam_question_id ?? null;
            if (!$questionId) {
                throw new \RuntimeException('Soal berhasil disalin, tetapi ID soal baru tidak ditemukan.');
            }

            if ($question->image_path) {
                $extension = pathinfo($question->image_path, PATHINFO_EXTENSION);
                $imagePath = 'exam-questions/' . $exam->exam_id . '/copy-' . Str::uuid()
                    . ($extension ? '.' . $extension : '');

                if (!Storage::disk('public')->copy($question->image_path, $imagePath)) {
                    throw new \RuntimeException('Gagal menyalin gambar soal dari ujian sumber.');
                }

                $connection->table('exam_questions')
                    ->where('exam_question_id', $questionId)
                    ->update(['image_path' => $imagePath]);
            }
        }

        $weightApplicator->apply((int) $exam->exam_id);

        return back()->with(
            'success',
            $sourceQuestions->count() . ' soal berhasil disalin dan bobot ujian disesuaikan otomatis.'
        );
    }

    public function updateQuestion(
        Request $request,
        Exam $exam,
        ExamQuestion $question,
        ExamWeightApplicator $weightApplicator
    ) {
        $this->own($request, $exam);
        if ($this->hasRunningSessions($exam)) {
            return back()->with('error', 'Soal dan bobot tidak dapat diubah saat ujian sedang berlangsung.');
        }

        abort_unless(
            $question->exam_id == $exam->exam_id,
            404
        );

        $data = $this->parseQuestion($request);

        if (is_string($data)) {
            return back()->withInput()->with('error', $data);
        }

        $connection = DB::connection('mysql_guru');

        // Pertahankan bobot soal sebelumnya
        $data['score_weight'] = $question->score_weight;

        // Ambil lokasi gambar lama
        $oldImage = $connection->table('exam_questions')
            ->where('exam_question_id', $question->exam_question_id)
            ->value('image_path');

        $newImage = null;

        // Jika guru mengunggah gambar baru
        if ($request->hasFile('image')) {
            $newImage = $request->file('image')->store(
                'exam-questions/' . $exam->exam_id,
                'public'
            );

            $data['image_path'] = $newImage;
        }

        // Simpan perubahan soal ke database
        $connection->table('exam_questions')
            ->where('exam_question_id', $question->exam_question_id)
            ->update([
                'question_text' => $data['question_text'],
                'question_type' => $data['question_type'],
                'options' => $data['options'] !== null
                    ? json_encode($data['options'], JSON_UNESCAPED_UNICODE)
                    : null,
                'correct_answer' => $data['correct_answer'] !== null
                    ? json_encode($data['correct_answer'], JSON_UNESCAPED_UNICODE)
                    : null,
                'score_weight' => $data['score_weight'],
                'image_path' => $newImage ?? $oldImage,
                'updated_at' => now(),
            ]);

        // Hapus gambar lama setelah gambar baru tersimpan
        if (
            $newImage &&
            $oldImage &&
            $oldImage !== $newImage
        ) {
            Storage::disk('public')->delete($oldImage);
        }

        $weightApplicator->apply((int) $exam->exam_id);

        return back()->with('success', 'Soal berhasil diperbarui dan bobot ujian disesuaikan otomatis.');
    }

    public function applySubjectWeights(Request $request, Exam $exam, ExamWeightApplicator $weightApplicator)
    {
        $this->own($request, $exam);
        if ($this->hasRunningSessions($exam)) {
            return back()->with('error', 'Bobot tidak dapat digenerate saat ujian sedang berlangsung.');
        }

        $result = $weightApplicator->apply((int) $exam->exam_id);

        return back()->with(
            'success',
            "Skema bobot "
                . strtolower($result['category'])
                . " diterapkan pada {$result['questions']} soal. Nilai {$result['recalculated_sessions']} sesi selesai ikut dihitung ulang."
        );
    }

    public function updateScore(
        Request $request,
        Exam $exam,
        ExamQuestion $question,
        ExamGrader $grader
    ) {
        $this->own($request, $exam);

        abort_unless((int) $question->exam_id === (int) $exam->exam_id, 404);
        if ($this->hasRunningSessions($exam)) {
            return back()->with('error', 'Bobot soal tidak dapat diubah saat ujian sedang berlangsung.');
        }

        $validated = $request->validate([
            'score_weight' => ['required', 'numeric', 'min:0', 'max:100', 'decimal:0,2'],
        ]);

        $connection = DB::connection('mysql_guru');
        $recalculated = $connection->transaction(function () use ($connection, $exam, $question, $validated, $grader): int {
            $currentQuestion = $connection->table('exam_questions')
                ->where('exam_question_id', $question->exam_question_id)
                ->where('exam_id', $exam->exam_id)
                ->lockForUpdate()
                ->first(['question_type', 'score_weight']);

            abort_if($currentQuestion === null, 404);

            $oldWeight = (float) $currentQuestion->score_weight;
            $newWeight = (float) $validated['score_weight'];

            if ($currentQuestion->question_type === 'esai' && abs($oldWeight - $newWeight) >= 0.005) {
                $answers = $connection->table('exam_answers')
                    ->where('exam_id', $exam->exam_id)
                    ->where('question_id', $question->exam_question_id)
                    ->whereNotNull('graded_at')
                    ->whereNotNull('score')
                    ->get(['students_id', 'score']);

                foreach ($answers as $answer) {
                    $connection->table('exam_answers')
                        ->where('exam_id', $exam->exam_id)
                        ->where('question_id', $question->exam_question_id)
                        ->where('students_id', $answer->students_id)
                        ->update([
                            'score' => ExamWeightApplicator::rescaleEssayScore(
                                (float) $answer->score,
                                $oldWeight,
                                $newWeight
                            ),
                            'updated_at' => now(),
                        ]);
                }
            }

            $connection->table('exam_questions')
                ->where('exam_question_id', $question->exam_question_id)
                ->update([
                    'score_weight' => $newWeight,
                    'updated_at' => now(),
                ]);

            return $this->recalculateExamSessions($exam, $grader, $connection);
        });

        return back()->with(
            'success',
            'Bobot soal berhasil diperbarui. Nilai ' . $recalculated . ' sesi selesai dihitung ulang.'
        );
    }

    public function destroyQuestion(
        Request $request,
        Exam $exam,
        ExamQuestion $question,
        ExamWeightApplicator $weightApplicator
    ) {
        $this->own($request, $exam);
        if ($this->hasRunningSessions($exam)) {
            return back()->with('error', 'Soal dan bobot tidak dapat diubah saat ujian sedang berlangsung.');
        }

        abort_unless(
            $question->exam_id == $exam->exam_id,
            404
        );

        // Ambil lokasi gambar sebelum soal dihapus
        $imagePath = DB::connection('mysql_guru')
            ->table('exam_questions')
            ->where('exam_question_id', $question->exam_question_id)
            ->value('image_path');

        // Hapus soal dari database
        DB::connection('mysql_guru')
            ->table('exam_questions')
            ->where('exam_question_id', $question->exam_question_id)
            ->delete();

        // Hapus file gambarnya
        if ($imagePath) {
            Storage::disk('public')->delete($imagePath);
        }

        $weightApplicator->apply((int) $exam->exam_id);

        return back()->with('success', 'Soal berhasil dihapus dan bobot ujian disesuaikan otomatis.');
    }

    private function hasRunningSessions(Exam $exam): bool
    {
        return ExamSession::on('mysql_guru')
            ->where('exam_id', $exam->exam_id)
            ->where('status', 'berlangsung')
            ->exists();
    }

    // =========================================================
    // PARSE DAN VALIDASI SOAL
    // =========================================================

    private function parseQuestion(Request $request): array|string
    {
        $request->validate([
            'question_type' => [
                'required',
                Rule::in(array_keys(config('school.question_types')))
            ],
            'question_text' => 'required|string',
            'score_weight' => ['nullable', 'numeric', 'min:0', 'max:100', 'decimal:0,2'],
            'image' => [
                'nullable',
                'image',
                'mimes:jpg,jpeg,png,webp',
                'max:5120',
            ],
        ]);

        $type = $request->input('question_type');

        $rawOptions = $request->input('options');

        $toLines = function (mixed $val): array {
            if (is_array($val)) {
                $items = array_map(fn ($v) => trim((string) $v), $val);
            } else {
                $items = array_map('trim', preg_split('/\R/', (string) $val) ?: []);
            }

            return array_values(array_filter(
                $items,
                fn ($v) => $v !== '' && $v !== '0'
            ));
        };

        $options = null;
        $key = null;

        switch ($type) {
            case 'pilihan_ganda':
                $options = $toLines($rawOptions);

                $key = $request->filled('key_single')
                    ? (int) $request->input('key_single') - 1
                    : null;
                break;

            case 'pilihan_ganda_kompleks':
                $options = $toLines($rawOptions);

                $key = array_values(array_unique(
                    array_map(
                        fn ($n) => (int) trim($n) - 1,
                        array_filter(
                            explode(',', (string) $request->input('key_multi')),
                            'strlen'
                        )
                    )
                ));
                break;

            case 'benar_salah':
                $options = [];
                $key = [];

                foreach ($toLines($rawOptions) as $line) {
                    [$text, $flag] = array_pad(
                        array_map('trim', explode('|', $line, 2)),
                        2,
                        ''
                    );

                    if ($text === '') {
                        continue;
                    }

                    $options[] = $text;

                    $key[] = in_array(
                        strtoupper($flag),
                        ['B', 'BENAR', 'TRUE'],
                        true
                    );
                }
                break;

            case 'menjodohkan':
                $options = [
                    'left' => [],
                    'right' => $toLines($request->input('pair_right')),
                ];

                $key = [];

                foreach ($toLines($request->input('pair_left')) as $i => $line) {
                    [$text, $num] = array_pad(
                        array_map('trim', explode('|', $line, 2)),
                        2,
                        '0'
                    );

                    $options['left'][] = $text;
                    $key[(string) $i] = (int) $num - 1;
                }
                break;
        }

        if ($err = ExamGrader::validateKey($type, $options, $key)) {
            return $err;
        }

        return [
            'question_text' => $request->input('question_text'),
            'question_type' => $type,
            'options' => $options,
            'correct_answer' => $key,
            'score_weight' => $request->filled('score_weight')
                ? (float) $request->input('score_weight')
                : 1,
        ];
    }

    // =========================================================
    // HASIL UJIAN DAN KOREKSI ESAI
    // =========================================================

    public function results(
        Request $request,
        Exam $exam,
        ExamGrader $grader
    ) {
        $this->own($request, $exam);

        // Tutup sesi yang waktunya habis
        $exam->sessions()
            ->where('status', 'berlangsung')
            ->with('exam')
            ->get()
            ->filter(fn ($s) => now()->gte($s->deadline()))
            ->each(fn ($s) => $grader->gradeSession($s, 'mysql_guru'));

        $exam->load(
            'classSubjectTeacher.subject',
            'classSubjectTeacher.schoolClass.students.user',
            'questions'
        );

        $sessions = $exam->sessions()
            ->with('student.user')
            ->withCount(['violations' => fn ($query) => $query
                ->whereRaw('exam_violations.exam_violation_id > COALESCE(exam_sessions.violation_start_id, 0)')])
            ->get()
            ->keyBy('student_id');

        $essayQuestionIds = $exam->questions
            ->where('question_type', 'esai')
            ->pluck('exam_question_id');
        $finishedSessions = $sessions->filter(fn ($session) =>
            in_array($session->status, ['selesai', 'keluar'], true)
            && ! $session->retake_token_required
        );
        $gradedEssayCounts = collect();

        if ($essayQuestionIds->isNotEmpty() && $finishedSessions->isNotEmpty()) {
            $gradedEssayCounts = DB::connection('mysql_guru')
                ->table('exam_answers')
                ->where('exam_id', $exam->exam_id)
                ->whereIn('question_id', $essayQuestionIds)
                ->whereIn('students_id', $finishedSessions->pluck('student_id'))
                ->whereNotNull('graded_at')
                ->whereNotNull('score')
                ->select('students_id')
                ->selectRaw('COUNT(DISTINCT question_id) AS graded_count')
                ->groupBy('students_id')
                ->pluck('graded_count', 'students_id');
        }

        $essayQuestionCount = $essayQuestionIds->count();
        $pendingEssayCount = max(
            0,
            ($essayQuestionCount * $finishedSessions->count()) - $gradedEssayCounts->sum()
        );

        $examResultsView = DB::connection('mysql_guru')
            ->table('v_exam_results')
            ->where('exam_id', $exam->exam_id)
            ->get()
            ->keyBy('exam_session_id');

        $examStats = DB::connection('mysql_guru')
            ->table('v_exam_statistics')
            ->where('exam_id', $exam->exam_id)
            ->first();

        $violationSummaries = DB::connection('mysql_guru')
            ->table('v_violation_summary')
            ->where('exam_id', $exam->exam_id)
            ->get()
            ->groupBy('exam_session_id');

        return view('guru.exams.results', compact(
            'exam',
            'sessions',
            'examResultsView',
            'examStats',
            'essayQuestionCount',
            'gradedEssayCounts',
            'pendingEssayCount',
            'violationSummaries'
        ));
    }

    public function recalculate(Request $request, Exam $exam, ExamGrader $grader)
    {
        $this->own($request, $exam);

        $connection = DB::connection('mysql_guru');
        $recalculated = $connection->transaction(
            fn () => $this->recalculateExamSessions($exam, $grader, $connection)
        );

        return redirect()
            ->route('guru.exams.results', $exam)
            ->with('success', "Nilai {$recalculated} sesi selesai berhasil dihitung ulang.");
    }

    public function printClassResults(Request $request, Exam $exam)
    {
        $this->own($request, $exam);

        $sessions = $exam->sessions()
            ->with('student.user')
            ->get();

        return $this->renderPrintResults($exam, $sessions, false);
    }

    public function printStudentResult(Request $request, Exam $exam, ExamSession $session)
    {
        $this->own($request, $exam);
        abort_unless((int) $session->exam_id === (int) $exam->exam_id, 404);

        return $this->renderPrintResults(
            $exam,
            collect([$session->load('student.user')]),
            true
        );
    }

    private function renderPrintResults(Exam $exam, Collection $sessions, bool $isIndividual)
    {
        $exam->load(
            'classSubjectTeacher.subject',
            'classSubjectTeacher.schoolClass',
            'classSubjectTeacher.teacher.user',
            'questions'
        );

        $examResults = DB::connection('mysql_guru')
            ->table('v_exam_results')
            ->where('exam_id', $exam->exam_id)
            ->whereIn('exam_session_id', $sessions->pluck('exam_session_id'))
            ->get()
            ->keyBy('exam_session_id');

        $essayQuestionIds = $exam->questions
            ->where('question_type', 'esai')
            ->pluck('exam_question_id');
        $gradedEssayCounts = collect();

        if ($essayQuestionIds->isNotEmpty() && $sessions->isNotEmpty()) {
            $gradedEssayCounts = DB::connection('mysql_guru')
                ->table('exam_answers')
                ->where('exam_id', $exam->exam_id)
                ->whereIn('question_id', $essayQuestionIds)
                ->whereIn('students_id', $sessions->pluck('student_id'))
                ->whereNotNull('graded_at')
                ->whereNotNull('score')
                ->select('students_id')
                ->selectRaw('COUNT(DISTINCT question_id) AS graded_count')
                ->groupBy('students_id')
                ->pluck('graded_count', 'students_id');
        }

        $reports = $sessions
            ->sortBy(fn (ExamSession $session) => $session->student?->user?->name ?? '')
            ->values()
            ->map(function (ExamSession $session) use ($exam, $examResults, $gradedEssayCounts, $essayQuestionIds) {
                $isFinished = in_array($session->status, ['selesai', 'keluar'], true)
                    && ! $session->retake_token_required;
                $result = $examResults->get($session->exam_session_id);
                $score = $isFinished && $result ? (float) $result->final_score : null;
                $pendingEssay = $score !== null
                    && (int) $gradedEssayCounts->get($session->student_id, 0) < $essayQuestionIds->count();

                $status = $session->retake_token_required
                    ? 'Menunggu token ujian ulang'
                    : match ($session->status) {
                        'selesai' => 'Selesai',
                        'keluar' => 'Dikeluarkan',
                        default => 'Berlangsung',
                    };

                return [
                    'session' => $session,
                    'student' => $session->student,
                    'score' => $score,
                    'status' => $status,
                    'grade_status' => $score === null
                        ? '-'
                        : ($pendingEssay
                            ? 'Menunggu koreksi esai'
                            : ($score >= $exam->pass_score ? 'Tuntas' : 'Remedial')),
                    'score_label' => $pendingEssay ? 'Sementara' : 'Nilai akhir',
                    'finished_at' => $session->finished_at ?? ($isFinished ? $session->updated_at : null),
                ];
            });

        return view('guru.exams.print-results', [
            'exam' => $exam,
            'reports' => $reports,
            'isIndividual' => $isIndividual,
            'printedAt' => now(),
        ]);
    }

    private function recalculateExamSessions(
        Exam $exam,
        ExamGrader $grader,
        Connection $connection
    ): int {
        $sessions = ExamSession::on('mysql_guru')
            ->where('exam_id', $exam->exam_id)
            ->whereIn('status', ['selesai', 'keluar'])
            ->get();

        foreach ($sessions as $session) {
            $grader->gradeAnswers($session, 'mysql_guru');

            $now = now();
            $connection->table('grades')->upsert(
                [[
                    'students_id' => $session->student_id,
                    'cst_id' => $exam->cst_id,
                    'grade_type' => $exam->exam_type,
                    'assignment_id' => null,
                    'exam_id' => $exam->exam_id,
                    'score' => $grader->finalScore($session, 'mysql_guru'),
                    'graded_by' => null,
                    'graded_at' => $now,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]],
                ['students_id', 'exam_id'],
                ['score', 'graded_at', 'updated_at']
            );
        }

        return $sessions->count();
    }

    public function session(Request $request, ExamSession $session, ExamGrader $grader)
    {
        $exam = $session->exam()
            ->with('questions', 'classSubjectTeacher.subject')
            ->first();

        Access::authorizeTeacher(
            $request->user(),
            $exam->classSubjectTeacher
        );

        $session->load('student.user', 'violations');

        $answers = $exam->answers()
            ->where('students_id', $session->student_id)
            ->get()
            ->keyBy('question_id');
        $totalScore = $grader->finalScore($session, 'mysql_guru');

        return view('guru.exams.session', compact(
            'session',
            'exam',
            'answers',
            'totalScore'
        ));
    }

    public function allowRetake(Request $request, ExamSession $session)
    {
        $validated = $request->validate([
            'reason' => 'required|string|min:5|max:255',
        ], [
            'reason.required' => 'Alasan mengizinkan ujian ulang wajib diisi.',
            'reason.min' => 'Alasan minimal 5 karakter.',
            'reason.max' => 'Alasan maksimal 255 karakter.',
        ]);

        $exam = Exam::on('mysql_guru')
            ->with('classSubjectTeacher')
            ->findOrFail($session->exam_id);

        Access::authorizeTeacher($request->user(), $exam->classSubjectTeacher);
        abort_unless($exam->isOpen(), 422, 'Ujian harus masih aktif untuk mengizinkan ujian ulang.');

        $connection = DB::connection('mysql_guru');
        $teacherNip = $request->user()->teacher->nip;
        $reopenedAt = now();

        $connection->transaction(function () use ($connection, $exam, $session, $reopenedAt) {
            $lockedSession = $connection->table('exam_sessions')
                ->where('exam_session_id', $session->exam_session_id)
                ->lockForUpdate()
                ->first();

            abort_unless($lockedSession, 404, 'Sesi ujian tidak ditemukan.');
            abort_unless(
                in_array($lockedSession->status, ['selesai', 'keluar'], true)
                    && ! $lockedSession->retake_token_required,
                422,
                'Ujian ulang hanya dapat diizinkan untuk sesi yang sudah berakhir dan belum menunggu token.'
            );

            $violationStartId = $connection->table('exam_violations')
                ->where('exam_session_id', $session->exam_session_id)
                ->max('exam_violation_id');

            $connection->table('grades')
                ->where('exam_id', $exam->exam_id)
                ->where('students_id', $lockedSession->student_id)
                ->delete();

            $updated = $connection->table('exam_sessions')
                ->where('exam_session_id', $session->exam_session_id)
                ->whereIn('status', ['selesai', 'keluar'])
                ->where('retake_token_required', false)
                ->update([
                    'status' => 'keluar',
                    'started_at' => null,
                    'violation_start_id' => $violationStartId,
                    'finished_at' => null,
                    'left_at' => null,
                    'token' => Str::random(40),
                    'retake_token_required' => true,
                    'updated_at' => $reopenedAt,
                ]);

            abort_unless($updated === 1, 409, 'Sesi berubah saat diproses. Muat ulang halaman dan coba lagi.');
        });

        Log::notice('Guru mengizinkan ujian ulang; sesi menunggu token siswa.', [
            'teacher_nip' => $teacherNip,
            'exam_id' => $exam->exam_id,
            'exam_session_id' => $session->exam_session_id,
            'student_id' => $session->student_id,
            'reason' => $validated['reason'],
        ]);
        Cache::forget('activity_log_summary');

        return redirect()
            ->route('guru.exams.results', $exam)
            ->with('success', 'Izin ujian ulang dicatat. Jawaban tetap tersimpan; minta siswa membuka kembali halaman ujian dan memasukkan token untuk memulai sesi baru.');
    }

    public function gradeEssay(Request $request, ExamSession $session)
    {
        $exam = $session->exam()
            ->with('classSubjectTeacher')
            ->first();

        Access::authorizeTeacher(
            $request->user(),
            $exam->classSubjectTeacher
        );

        $essayQuestions = $exam->questions()
            ->where('question_type', 'esai')
            ->get(['exam_question_id', 'score_weight'])
            ->keyBy('exam_question_id');

        $rules = [
            'scores' => 'required|array',
            'scores.*' => 'nullable|numeric|min:0|max:100',
        ];
        foreach ($essayQuestions as $question) {
            $rules['scores.'.$question->exam_question_id] = [
                'nullable',
                'numeric',
                'min:0',
                'max:'.$question->score_weight,
            ];
        }

        $v = $request->validate($rules);

        $teacherNip = $request->user()->teacher->nip;
        $connection = DB::connection('mysql_guru');

        foreach ($v['scores'] as $questionId => $score) {
            if (
                $score === null ||
                !$essayQuestions->has((int) $questionId)
            ) {
                continue;
            }

            $now = now();
            $connection->table('exam_answers')->upsert(
                [[
                    'exam_id' => $exam->exam_id,
                    'students_id' => $session->student_id,
                    'question_id' => (int) $questionId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]],
                ['question_id', 'students_id'],
                ['updated_at']
            );

            $connection->select(
                'CALL sp_grade_exam_essay(?, ?, ?, ?)',
                [
                    $session->exam_session_id,
                    (int) $questionId,
                    $teacherNip,
                    (float) $score,
                ]
            );
        }

        return back()->with(
            'success',
            'Nilai esai tersimpan dan nilai akhir ujian berhasil disinkronkan.'
        );
    }

    public function forceFinish(Request $request, ExamSession $session)
    {
        $exam = $session->exam()
            ->with('classSubjectTeacher')
            ->first();

        Access::authorizeTeacher(
            $request->user(),
            $exam->classSubjectTeacher
        );

        $request->validate([
            'reason' => 'nullable|string|max:255',
        ]);

        DB::connection('mysql_guru')->select(
            'CALL sp_force_finish_session(?, ?, ?)',
            [
                $session->exam_session_id,
                $request->user()->teacher->nip,
                $request->input('reason', 'Dihentikan paksa oleh guru'),
            ]
        );

        return back()->with(
            'success',
            'Sesi ujian siswa berhasil dihentikan paksa dan nilai telah direkam.'
        );
    }
}
