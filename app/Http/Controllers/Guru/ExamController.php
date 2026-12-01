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
use Illuminate\Http\Request;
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

        return view('guru.exams.show', compact('exam', 'examToken', 'sourceExams'));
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

    public function storeQuestion(Request $request, Exam $exam)
    {
        $this->own($request, $exam);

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

        return back()->with('success', 'Soal berhasil ditambahkan.');
    }

    public function copyQuestions(Request $request, Exam $exam)
    {
        $this->own($request, $exam);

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

        return back()->with('success', $sourceQuestions->count() . ' soal berhasil disalin dari ujian sumber.');
    }

    public function updateQuestion(
        Request $request,
        Exam $exam,
        ExamQuestion $question
    ) {
        $this->own($request, $exam);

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

        return back()->with('success', 'Soal berhasil diperbarui.');
    }

    public function updateScore(
        Request $request,
        Exam $exam,
        ExamQuestion $question
    ) {
        $this->own($request, $exam);

        abort_unless(
            $question->exam_id == $exam->exam_id,
            404
        );

        $request->validate([
            'score_weight' => ['required', 'numeric', 'min:0', 'max:100', 'decimal:0,2'],
        ]);

        DB::connection('mysql_guru')
            ->table('exam_questions')
            ->where('exam_question_id', $question->exam_question_id)
            ->update([
                'score_weight' => $request->input('score_weight'),
                'updated_at' => now(),
            ]);

        return back()->with(
            'success',
            'Bobot soal berhasil diperbarui. Jika sudah ada sesi selesai, hitung ulang nilai dari halaman rekap.'
        );
    }

    public function applyTypeWeights(Request $request, Exam $exam)
    {
        $this->own($request, $exam);

        $types = array_keys(config('school.question_types'));
        $combinedType = 'pgk_benar_salah';
        $acceptedTypes = [...$types, $combinedType];
        $rules = ['weights' => 'required|array'];
        foreach ($acceptedTypes as $type) {
            $rules['weights.'.$type] = ['nullable', 'numeric', 'min:0', 'max:100', 'decimal:0,2'];
        }

        $validated = $request->validate($rules);
        $submittedWeights = $request->input('weights', []);
        $unknownTypes = array_diff(array_keys($submittedWeights), $acceptedTypes);

        if ($unknownTypes !== []) {
            return back()->withErrors([
                'weights' => 'Tipe soal yang dipilih tidak valid.',
            ])->withInput();
        }

        $weights = collect($validated['weights'])
            ->filter(fn ($weight) => $weight !== null && $weight !== '')
            ->map(fn ($weight) => (float) $weight);

        if ($weights->has($combinedType)) {
            $combinedWeight = $weights->pull($combinedType);
            foreach (['pilihan_ganda_kompleks', 'benar_salah'] as $type) {
                if (! $weights->has($type)) {
                    $weights->put($type, $combinedWeight);
                }
            }
        }

        if ($weights->isEmpty()) {
            return back()->withErrors([
                'weights' => 'Isi minimal satu bobot tipe soal yang ingin diterapkan.',
            ])->withInput();
        }

        $connection = DB::connection('mysql_guru');
        $updated = $connection->transaction(function () use ($connection, $exam, $weights) {
            $updated = 0;

            foreach ($weights as $type => $weight) {
                $questions = $connection->table('exam_questions')
                    ->where('exam_id', $exam->exam_id)
                    ->where('question_type', $type);
                $count = (clone $questions)->count();

                if ($count > 0) {
                    $questions->update([
                        'score_weight' => $weight,
                        'updated_at' => now(),
                    ]);
                    $updated += $count;
                }
            }

            return $updated;
        });

        if ($updated === 0) {
            return back()->with('error', 'Tidak ada soal dengan tipe yang dipilih pada ujian ini.');
        }

        return back()->with(
            'success',
            "Bobot berhasil diterapkan pada {$updated} soal. Hitung ulang nilai di halaman hasil jika sudah ada sesi yang selesai."
        );
    }

    public function generateQuestions(Request $request, Exam $exam)
    {
        $this->own($request, $exam);

        $validated = $request->validate([
            'generation' => ['required', 'array'],
            'generation.pilihan_ganda_count' => ['required', 'integer', 'min:0', 'max:200'],
            'generation.pilihan_ganda_weight' => ['nullable', 'numeric', 'min:0', 'max:100', 'decimal:0,2'],
            'generation.pgk_count' => ['required', 'integer', 'min:0', 'max:200'],
            'generation.benar_salah_count' => ['required', 'integer', 'min:0', 'max:200'],
            'generation.pgk_benar_salah_weight' => ['nullable', 'numeric', 'min:0', 'max:100', 'decimal:0,2'],
            'generation.menjodohkan_count' => ['required', 'integer', 'min:0', 'max:200'],
            'generation.menjodohkan_weight' => ['nullable', 'numeric', 'min:0', 'max:100', 'decimal:0,2'],
            'generation.esai_count' => ['required', 'integer', 'min:0', 'max:200'],
            'generation.esai_weight' => ['nullable', 'numeric', 'min:0', 'max:100', 'decimal:0,2'],
        ]);

        $configuration = $validated['generation'];
        $sections = [
            [
                'count' => (int) $configuration['pilihan_ganda_count'],
                'weight' => $configuration['pilihan_ganda_weight'] ?? null,
                'types' => ['pilihan_ganda' => (int) $configuration['pilihan_ganda_count']],
            ],
            [
                'count' => (int) $configuration['pgk_count'] + (int) $configuration['benar_salah_count'],
                'weight' => $configuration['pgk_benar_salah_weight'] ?? null,
                'types' => [
                    'pilihan_ganda_kompleks' => (int) $configuration['pgk_count'],
                    'benar_salah' => (int) $configuration['benar_salah_count'],
                ],
            ],
            [
                'count' => (int) $configuration['menjodohkan_count'],
                'weight' => $configuration['menjodohkan_weight'] ?? null,
                'types' => ['menjodohkan' => (int) $configuration['menjodohkan_count']],
            ],
            [
                'count' => (int) $configuration['esai_count'],
                'weight' => $configuration['esai_weight'] ?? null,
                'types' => ['esai' => (int) $configuration['esai_count']],
            ],
        ];

        $totalQuestions = array_sum(array_column($sections, 'count'));
        $totalWeight = 0.0;
        foreach ($sections as $section) {
            if ($section['count'] > 0 && ($section['weight'] === null || $section['weight'] === '')) {
                throw ValidationException::withMessages([
                    'generation' => 'Isi bobot per soal untuk setiap bagian yang memiliki jumlah soal.',
                ]);
            }

            $totalWeight += $section['count'] * (float) ($section['weight'] ?? 0);
        }

        if ($totalQuestions === 0) {
            throw ValidationException::withMessages([
                'generation' => 'Tentukan jumlah minimal satu soal sebelum membuat soal.',
            ]);
        }

        if (abs($totalWeight - 100) >= 0.005) {
            throw ValidationException::withMessages([
                'generation' => 'Total bobot harus tepat 100 poin sebelum soal dapat dibuat.',
            ]);
        }

        $connection = DB::connection('mysql_guru');
        $generatedCount = 0;

        $connection->transaction(function () use (
            $connection,
            $exam,
            $sections,
            &$generatedCount
        ) {
            $currentExam = $connection->table('exams')
                ->where('exam_id', $exam->exam_id)
                ->lockForUpdate()
                ->first(['is_published']);

            $hasActiveSessions = $connection->table('exam_sessions')
                ->where('exam_id', $exam->exam_id)
                ->where('status', 'berlangsung')
                ->exists();
            $hasAnswers = $connection->table('exam_answers')
                ->where('exam_id', $exam->exam_id)
                ->exists();

            if ($currentExam?->is_published || $hasActiveSessions || $hasAnswers) {
                throw ValidationException::withMessages([
                    'generation' => 'Soal baru hanya dapat ditambahkan saat ujian belum dipublikasikan, tidak ada sesi aktif, dan belum ada jawaban siswa.',
                ]);
            }

            $rows = [];
            foreach ($sections as $section) {
                $weight = (float) ($section['weight'] ?? 0);

                foreach ($section['types'] as $type => $count) {
                    for ($index = 1; $index <= $count; $index++) {
                        $label = config('school.question_types.'.$type, $type);
                        $rows[] = [
                            'exam_id' => $exam->exam_id,
                            'question_type' => $type,
                            'question_text' => "Soal baru {$label} #{$index} - silakan lengkapi sebelum ujian digunakan.",
                            'options' => null,
                            'correct_answer' => null,
                            'score_weight' => $weight,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ];
                    }
                }
            }

            $connection->table('exam_questions')->insert($rows);
            $generatedCount = count($rows);
        });

        return back()->with(
            'success',
            "{$generatedCount} soal baru berhasil ditambahkan. Soal yang sudah ada tetap dipertahankan. Lengkapi isi soal dan kuncinya sebelum ujian digunakan."
        );
    }

    public function destroyQuestion(
        Request $request,
        Exam $exam,
        ExamQuestion $question
    ) {
        $this->own($request, $exam);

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

        return back()->with('success', 'Soal berhasil dihapus.');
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

        $exam->load('classSubjectTeacher');
        $connection = DB::connection('mysql_guru');
        $sessions = $exam->sessions()
            ->whereIn('status', ['selesai', 'keluar'])
            ->get();

        $connection->transaction(function () use ($connection, $exam, $sessions, $grader) {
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
        });

        return redirect()
            ->route('guru.exams.results', $exam)
            ->with('success', "Nilai {$sessions->count()} sesi selesai berhasil dihitung ulang.");
    }

    public function session(Request $request, ExamSession $session)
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

        return view('guru.exams.session', compact(
            'session',
            'exam',
            'answers'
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
