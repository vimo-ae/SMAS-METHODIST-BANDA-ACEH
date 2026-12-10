@extends('layouts.public')

@section('title', 'Hasil Nilai Ujian | SMAS Methodist Banda Aceh')

@section('content')
    <div class="mx-auto w-full max-w-6xl px-4 py-12 sm:px-6 sm:py-16 lg:px-8">
        <div class="flex flex-col gap-5 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <a href="{{ route('cek-nilai-ujian.index') }}" class="inline-flex items-center gap-2 text-sm font-semibold text-navy transition hover:text-softblue">
                    <span aria-hidden="true">&larr;</span> Kembali ke Form Cek Nilai
                </a>
                <p class="mt-6 text-xs font-bold uppercase tracking-[.18em] text-softblue">Hasil Akademik</p>
                <h1 class="mt-2 font-serif text-3xl font-bold text-navy sm:text-4xl">{{ $student->student_name ?? 'Siswa' }}</h1>
                <p class="mt-2 text-sm text-slate-600">
                    {{ $student->class_name ?? 'Kelas belum ditentukan' }} · Riwayat ujian yang telah selesai
                </p>
            </div>
            <a href="{{ url('/') }}" class="inline-flex w-fit items-center gap-2 rounded-full border border-slate-200 bg-white px-4 py-2.5 text-sm font-semibold text-navy shadow-sm transition hover:bg-slate-50">
                Beranda
            </a>
        </div>

        <div class="mt-8 rounded-2xl border border-blue-100 bg-blue-50/70 p-4 text-sm leading-6 text-blue-900">
            Skor objektif mencakup pilihan ganda dan tipe soal non-esai. Nilai akhir berstatus sementara jika masih ada jawaban esai yang menunggu koreksi.
        </div>

        <section aria-labelledby="exam-results-heading" class="mt-8">
            <h2 id="exam-results-heading" class="sr-only">Daftar hasil ujian</h2>
            <div class="space-y-5">
                @forelse ($exams as $exam)
                    @php
                        $essayCount = (int) $exam->essay_count;
                        $pendingEssayCount = (int) $exam->pending_essay_count;
                        $isFinal = $pendingEssayCount === 0;
                        $resultDate = $exam->finished_at ?? $exam->left_at ?? $exam->updated_at;
                    @endphp

                    <article class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                        <div class="flex flex-col gap-4 border-b border-slate-100 bg-white p-5 sm:flex-row sm:items-start sm:justify-between sm:p-6">
                            <div>
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="rounded-full bg-blue-50 px-3 py-1 text-[10px] font-bold uppercase tracking-wider text-navy">
                                        {{ strtoupper($exam->exam_type) }}
                                    </span>
                                    <span class="rounded-full px-3 py-1 text-[10px] font-bold uppercase tracking-wider {{ $exam->status === 'selesai' ? 'bg-emerald-50 text-emerald-700' : 'bg-amber-50 text-amber-700' }}">
                                        {{ $exam->status === 'selesai' ? 'Selesai' : 'Dihentikan' }}
                                    </span>
                                </div>
                                <h3 class="mt-3 font-serif text-xl font-bold text-navy">{{ $exam->title }}</h3>
                                <p class="mt-1 text-sm text-slate-600">{{ $exam->subject_name }} · {{ $exam->class_name }}</p>
                                <p class="mt-2 text-xs text-slate-500">
                                    Selesai:
                                    {{ $resultDate ? \Carbon\Carbon::parse($resultDate)->translatedFormat('d M Y, H:i') : 'Waktu tidak tersedia' }}
                                </p>
                            </div>
                        </div>

                        <div class="grid gap-3 p-5 sm:grid-cols-2 lg:grid-cols-4 sm:p-6">
                            <div class="rounded-xl border border-slate-100 bg-slate-50 p-4">
                                <p class="text-xs font-semibold text-slate-500">Skor Objektif</p>
                                <p class="mt-1 text-2xl font-bold text-navy">
                                    {{ number_format((float) $exam->objective_score, 2) }}
                                    <span class="text-base font-semibold text-slate-400">/ {{ number_format((float) $exam->objective_max_score, 2) }}</span>
                                </p>
                                <p class="mt-1 text-[11px] text-slate-500">Poin diperoleh / maksimal · Pilihan ganda dan soal non-esai</p>
                            </div>

                            <div class="rounded-xl border border-slate-100 bg-slate-50 p-4">
                                <p class="text-xs font-semibold text-slate-500">Skor Esai</p>
                                @if ($essayCount === 0)
                                    <p class="mt-1 text-base font-semibold text-slate-500">Tidak ada soal esai</p>
                                @else
                                    <p class="mt-1 text-2xl font-bold text-navy">
                                        {{ number_format((float) $exam->essay_score, 2) }}
                                        <span class="text-base font-semibold text-slate-400">/ {{ number_format((float) $exam->essay_max_score, 2) }}</span>
                                    </p>
                                    <p class="mt-1 text-[11px] {{ $pendingEssayCount > 0 ? 'font-semibold text-amber-700' : 'text-slate-500' }}">
                                        {{ $essayCount - $pendingEssayCount }} dari {{ $essayCount }} soal dikoreksi
                                        @if ($pendingEssayCount > 0)
                                            · {{ $pendingEssayCount }} menunggu
                                        @endif
                                    </p>
                                @endif
                            </div>

                            <div class="rounded-xl border {{ $isFinal ? 'border-blue-100 bg-blue-50/70' : 'border-amber-100 bg-amber-50/70' }} p-4">
                                <p class="text-xs font-semibold {{ $isFinal ? 'text-blue-700' : 'text-amber-700' }}">
                                    {{ $isFinal ? 'Nilai Akhir' : 'Nilai Sementara' }}
                                </p>
                                <p class="mt-1 text-2xl font-bold {{ $isFinal ? 'text-navy' : 'text-amber-800' }}">{{ number_format((float) $exam->final_score, 2) }}</p>
                                <p class="mt-1 text-[11px] text-slate-600">Batas kelulusan: {{ number_format((float) $exam->pass_score, 2) }}</p>
                            </div>

                            <div class="rounded-xl border border-slate-100 bg-slate-50 p-4">
                                <p class="text-xs font-semibold text-slate-500">Keterangan</p>
                                @if (!$isFinal)
                                    <p class="mt-2 text-sm font-bold text-amber-700">Menunggu koreksi esai</p>
                                @elseif ((float) $exam->final_score >= (float) $exam->pass_score)
                                    <p class="mt-2 text-sm font-bold text-emerald-700">Mencapai batas kelulusan</p>
                                @else
                                    <p class="mt-2 text-sm font-bold text-rose-700">Belum mencapai batas kelulusan</p>
                                @endif
                            </div>
                        </div>

                        @php
                            $questionScores = $questionResults->get($exam->exam_id, collect());
                        @endphp
                        <details class="border-t border-slate-100 px-5 py-4 sm:px-6">
                            <summary class="cursor-pointer text-sm font-bold text-navy hover:text-softblue">
                                Lihat jawaban, kunci, dan skor per soal
                            </summary>
                            <div class="mt-4 space-y-3">
                                @forelse ($questionScores as $index => $questionScore)
                                    @php
                                        $isPendingEssay = $questionScore->question_type === 'esai'
                                            && ($questionScore->graded_at === null || $questionScore->score === null);
                                        $decodeJson = static function ($value): array {
                                            if (is_array($value)) {
                                                return $value;
                                            }

                                            if (! is_string($value)) {
                                                return [];
                                            }

                                            $decoded = json_decode($value, true);

                                            return is_array($decoded) ? $decoded : [];
                                        };
                                        $decodeValue = static function ($value): mixed {
                                            if (! is_string($value)) {
                                                return $value;
                                            }

                                            $decoded = json_decode($value, true);

                                            return json_last_error() === JSON_ERROR_NONE ? $decoded : $value;
                                        };
                                        $options = $decodeJson($questionScore->options);
                                        $correctAnswer = $decodeJson($questionScore->correct_answer);
                                        $studentAnswer = $decodeJson($questionScore->answer);
                                        $questionType = strtolower(trim((string) $questionScore->question_type));
                                        $answerLabel = 'Belum dijawab';
                                        $keyLabel = 'Kunci jawaban tidak ditampilkan untuk esai';

                                        if ($questionType === 'pilihan_ganda') {
                                            $decodedStudentAnswer = $decodeValue($questionScore->answer);
                                            $decodedCorrectAnswer = $decodeValue($questionScore->correct_answer);
                                            $rawAnswer = is_array($decodedStudentAnswer)
                                                ? array_values($decodedStudentAnswer)[0] ?? null
                                                : $decodedStudentAnswer;
                                            $answerIndex = is_numeric($rawAnswer) ? (int) $rawAnswer : null;
                                            $rawKey = is_array($decodedCorrectAnswer)
                                                ? array_values($decodedCorrectAnswer)[0] ?? null
                                                : $decodedCorrectAnswer;
                                            $keyIndex = is_numeric($rawKey)
                                                ? (int) $rawKey
                                                : null;
                                            $answerLabel = $answerIndex !== null && array_key_exists($answerIndex, $options)
                                                ? chr(65 + $answerIndex).' · '.$options[$answerIndex]
                                                : ($rawAnswer !== null && $rawAnswer !== '' ? (string) $rawAnswer : 'Belum dijawab');
                                            $keyLabel = $keyIndex !== null && array_key_exists($keyIndex, $options)
                                                ? chr(65 + $keyIndex).' · '.$options[$keyIndex]
                                                : 'Kunci jawaban tidak tersedia';
                                        } elseif ($questionType === 'pilihan_ganda_kompleks') {
                                            $selectedIndexes = array_values($studentAnswer);
                                            $correctIndexes = array_values($correctAnswer);
                                            $answerLabel = collect($selectedIndexes)
                                                ->map(fn ($item) => is_numeric($item) && array_key_exists((int) $item, $options)
                                                    ? chr(65 + (int) $item).' · '.$options[(int) $item]
                                                    : 'Pilihan tidak dikenali')
                                                ->implode(', ') ?: 'Belum dijawab';
                                            $keyLabel = collect($correctIndexes)
                                                ->map(fn ($item) => is_numeric($item) && array_key_exists((int) $item, $options)
                                                    ? chr(65 + (int) $item).' · '.$options[(int) $item]
                                                    : 'Pilihan tidak dikenali')
                                                ->implode(', ') ?: 'Kunci jawaban tidak tersedia';
                                        } elseif ($questionType === 'benar_salah') {
                                            $answerLabel = collect(array_values($options))
                                                ->map(function ($statement, $index) use ($studentAnswer) {
                                                    $value = array_key_exists($index, $studentAnswer)
                                                        ? \App\Services\ExamGrader::booleanValue($studentAnswer[$index])
                                                        : null;

                                                    return ($index + 1).'. '.$statement.' — '
                                                        . ($value === null ? 'Belum dijawab' : ($value ? 'Benar' : 'Salah'));
                                                })
                                                ->implode("\n");
                                            $keyLabel = collect(array_values($options))
                                                ->map(function ($statement, $index) use ($correctAnswer) {
                                                    $value = array_key_exists($index, $correctAnswer)
                                                        ? \App\Services\ExamGrader::booleanValue($correctAnswer[$index])
                                                        : null;

                                                    return ($index + 1).'. '.$statement.' — '
                                                        . ($value === null ? 'Kunci tidak tersedia' : ($value ? 'Benar' : 'Salah'));
                                                })
                                                ->implode("\n");
                                        } elseif ($questionType === 'menjodohkan') {
                                            $leftOptions = array_values($options['left'] ?? []);
                                            $rightOptions = array_values($options['right'] ?? []);
                                            $answerLabel = collect($leftOptions)
                                                ->map(function ($statement, $index) use ($studentAnswer, $rightOptions) {
                                                    $rightIndex = array_key_exists($index, $studentAnswer)
                                                        ? (int) $studentAnswer[$index]
                                                        : null;

                                                    return ($index + 1).'. '.$statement.' → '
                                                        . ($rightIndex !== null && array_key_exists($rightIndex, $rightOptions)
                                                            ? $rightOptions[$rightIndex]
                                                            : 'Belum dijawab');
                                                })
                                                ->implode("\n");
                                            $keyLabel = collect($leftOptions)
                                                ->map(function ($statement, $index) use ($correctAnswer, $rightOptions) {
                                                    $rightIndex = array_key_exists($index, $correctAnswer)
                                                        ? (int) $correctAnswer[$index]
                                                        : null;

                                                    return ($index + 1).'. '.$statement.' → '
                                                        . ($rightIndex !== null && array_key_exists($rightIndex, $rightOptions)
                                                            ? $rightOptions[$rightIndex]
                                                            : 'Kunci tidak tersedia');
                                                })
                                                ->implode("\n");
                                        } elseif ($questionType === 'esai') {
                                            $answerLabel = is_string($questionScore->answer) && $questionScore->answer !== ''
                                                ? $questionScore->answer
                                                : 'Belum dijawab';
                                        }
                                    @endphp
                                    <div class="rounded-xl border border-slate-200 bg-slate-50 p-4">
                                        <div class="flex flex-wrap items-start justify-between gap-3">
                                            <div>
                                                <p class="text-xs font-bold text-slate-700">
                                                    Soal {{ $index + 1 }}
                                                    <span class="font-medium text-slate-400">· {{ \Illuminate\Support\Str::headline($questionScore->question_type) }}</span>
                                                </p>
                                                @if ($isPendingEssay)
                                                    <p class="mt-1 text-[11px] font-semibold text-amber-700">Menunggu koreksi guru</p>
                                                @endif
                                            </div>
                                            <span class="shrink-0 text-sm font-black {{ $isPendingEssay ? 'text-amber-700' : 'text-navy' }}">
                                                {{ $isPendingEssay ? '—' : number_format((float) ($questionScore->score ?? 0), 2) }}
                                                <span class="text-xs font-semibold text-slate-400">/ {{ number_format((float) $questionScore->score_weight, 2) }}</span>
                                            </span>
                                        </div>
                                        <p class="mt-3 text-sm font-semibold leading-6 text-slate-800">
                                            {!! $questionScore->question_text !!}
                                        </p>
                                        <div class="mt-3 grid gap-3 lg:grid-cols-2">
                                            <div class="rounded-lg border border-slate-200 bg-white p-3">
                                                <p class="text-[10px] font-bold uppercase tracking-wide text-slate-400">Jawaban Siswa</p>
                                                <div class="mt-1 text-sm leading-6 text-slate-700">{!! nl2br(e($answerLabel)) !!}</div>
                                            </div>
                                            <div class="rounded-lg border border-blue-100 bg-blue-50/60 p-3">
                                                <p class="text-[10px] font-bold uppercase tracking-wide text-blue-700">Kunci Jawaban</p>
                                                <div class="mt-1 text-sm leading-6 text-blue-900">{!! nl2br(e($keyLabel)) !!}</div>
                                            </div>
                                        </div>
                                    </div>
                                @empty
                                    <p class="text-sm text-slate-500">Rincian soal tidak tersedia.</p>
                                @endforelse
                            </div>
                        </details>
                    </article>
                @empty
                    <div class="rounded-2xl border border-dashed border-slate-300 bg-white px-6 py-14 text-center">
                        <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-full bg-blue-50 text-navy">
                            <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                            </svg>
                        </div>
                        <h2 class="mt-4 font-serif text-xl font-bold text-navy">Belum ada hasil ujian</h2>
                        <p class="mt-2 text-sm text-slate-500">Ujian yang sudah selesai akan tampil di halaman ini.</p>
                    </div>
                @endforelse
            </div>
        </section>
    </div>
@endsection
