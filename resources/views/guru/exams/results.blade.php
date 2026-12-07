<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-col gap-1.5 py-0.5">
            <div>
                <p class="text-[10px] sm:text-xs font-bold uppercase tracking-[.2em] text-[#267BB5]">Methodist Learning Space</p>
                <h2 class="break-words font-bold text-xl text-slate-800 leading-tight">
                    Hasil Ujian: {{ $exam->title }}
                </h2>
            </div>
            <div>
                <span class="inline-flex items-center gap-1.5 rounded-full border border-indigo-100 bg-indigo-50 px-3 py-1 text-xs font-semibold text-indigo-800 shadow-sm">
                    <span class="h-2 w-2 rounded-full bg-indigo-500"></span>
                    {{ $exam->classSubjectTeacher?->schoolClass?->name }} — {{ $exam->classSubjectTeacher?->subject?->name }}
                </span>
            </div>
        </div>
    </x-slot>

    <div class="min-h-screen bg-[#FAF9F6] py-8">
        <div class="mx-auto max-w-7xl sm:px-6 lg:px-8 space-y-6">

            {{-- BREADCRUMB dan TOMBOL KEMBALI --}}
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="flex items-center gap-2 text-xs font-medium text-slate-400">
                    <a href="{{ route('guru.exams.index') }}" class="transition hover:text-blue-600">
                        E-Exam
                    </a>
                    <span>/</span>
                    <span class="font-bold text-blue-700">Hasil dan Nilai</span>
                </div>

                <a href="{{ route('guru.exams.index') }}"
                   class="inline-flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-4 py-2 text-xs font-bold text-slate-600 shadow-sm transition hover:border-blue-200 hover:bg-blue-50 hover:text-blue-700">
                    <span>←</span>
                    <span>Kembali ke Daftar Ujian</span>
                </a>
            </div>

            @if (session('success'))
                <div class="rounded-2xl border border-emerald-200 bg-emerald-50 p-4 text-sm font-semibold text-emerald-800">
                    {{ session('success') }}
                </div>
            @endif
            @if (session('error'))
                <div class="rounded-2xl border border-rose-200 bg-rose-50 p-4 text-sm font-semibold text-rose-800">
                    {{ session('error') }}
                </div>
            @endif
            @if ($errors->any())
                <div class="rounded-2xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-800">
                    <ul class="list-inside list-disc space-y-1">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            {{-- RINGKASAN STATISTIK UJIAN (Dari View v_exam_statistics) --}}
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div class="rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-200">
                    <div class="text-xs font-semibold text-slate-500">Esai menunggu koreksi</div>
                    <div class="mt-1 text-2xl font-bold text-amber-600">{{ $pendingEssayCount }}</div>
                </div>
                <div class="rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-200">
                    <div class="text-xs font-semibold text-slate-500">Total pelanggaran tercatat</div>
                    <div class="mt-1 text-2xl font-bold text-rose-600">
                        {{ $violationSummaries->flatten(1)->sum('total') }}
                    </div>
                </div>
            </div>

            @if(isset($examStats))
                <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
                    <div class="bg-white p-4 rounded-2xl shadow-sm ring-1 ring-slate-200">
                        <div class="text-xs font-semibold text-slate-500">Rata-rata Nilai</div>
                        <div class="text-2xl font-bold text-[#123B60] mt-1">{{ $examStats->avg_score ?? '0.00' }}</div>
                    </div>
                    <div class="bg-white p-4 rounded-2xl shadow-sm ring-1 ring-slate-200">
                        <div class="text-xs font-semibold text-slate-500">Nilai Tertinggi / Terendah</div>
                        <div class="text-2xl font-bold text-slate-800 mt-1">
                            {{ $examStats->max_score ?? '0' }} <span class="text-sm font-normal text-slate-400">/ {{ $examStats->min_score ?? '0' }}</span>
                        </div>
                    </div>
                    <div class="bg-white p-4 rounded-2xl shadow-sm ring-1 ring-slate-200">
                        <div class="text-xs font-semibold text-slate-500">Tingkat Ketuntasan (KKM {{ $exam->pass_score }})</div>
                        <div class="text-2xl font-bold text-emerald-600 mt-1">{{ $examStats->pass_rate ?? '0' }}%</div>
                    </div>
                    <div class="bg-white p-4 rounded-2xl shadow-sm ring-1 ring-slate-200">
                        <div class="text-xs font-semibold text-slate-500">Sesi Selesai</div>
                        <div class="text-2xl font-bold text-slate-800 mt-1">
                            {{ $examStats->finished_sessions ?? 0 }} <span class="text-sm font-normal text-slate-400">/ {{ $examStats->total_sessions ?? $sessions->count() }}</span>
                        </div>
                    </div>
                </div>
            @endif
            
            <div class="min-w-0 rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-200 sm:p-6">
                <div class="mb-6 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h3 class="text-lg font-bold text-slate-800">Daftar Nilai Siswa</h3>
                        <p class="mt-1 text-xs text-slate-500">Jalankan hitung ulang setelah bobot soal diubah agar nilai per soal dan rekap ikut diperbarui.</p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="text-xs font-bold text-[#123B60] bg-[#E8F1F8] px-3 py-1.5 rounded-xl">
                            Total Peserta: {{ $sessions->count() }} Siswa
                        </span>
                        <button type="button"
                                id="print-class-results"
                                data-print-url="{{ route('guru.exams.results.print', $exam) }}"
                                class="inline-flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-4 py-2 text-xs font-bold text-slate-700 shadow-sm transition hover:bg-slate-50 disabled:cursor-wait disabled:opacity-60">
                            Cetak Rekap Kelas
                        </button>
                        <form action="{{ route('guru.exams.recalculate', $exam) }}" method="POST" onsubmit="return confirm('Hitung ulang nilai seluruh sesi ujian yang sudah selesai berdasarkan bobot dan kunci saat ini?');">
                            @csrf
                            <button type="submit" class="inline-flex items-center gap-2 rounded-xl bg-[#123B60] px-4 py-2 text-xs font-bold text-white shadow-sm transition hover:bg-[#0B2B48]">
                                Hitung Ulang Nilai
                            </button>
                        </form>
                    </div>
                </div>

                <div class="hidden overflow-x-auto rounded-xl border border-slate-200 xl:block">
                    <table class="w-full min-w-[1050px] text-left text-sm text-slate-600 whitespace-nowrap">
                        <thead class="bg-slate-50 text-xs uppercase text-slate-700 border-b border-slate-200">
                            <tr>
                                <th class="px-4 py-3">Nama Siswa</th>
                                <th class="px-4 py-3 text-center">Waktu dan Durasi</th>
                                <th class="px-4 py-3 text-center">Status dan Pelanggaran</th>
                                <th class="px-4 py-3 text-center">Nilai Akhir</th>
                                <th class="px-4 py-3 text-center">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200">
                            @forelse($sessions as $session)
                                @php
                                    // Ambil hasil kalkulasi dari Database View v_exam_results
                                    $res = isset($examResultsView) ? $examResultsView->get($session->exam_session_id) : null;
                                    $finalScore = $res ? (float) $res->final_score : 0;
                                    $isFinished = in_array($session->status, ['selesai', 'keluar'], true)
                                        && ! $session->retake_token_required;
                                    $waktuSelesai = $session->finished_at ?? ($isFinished ? $session->updated_at : null);
                                    $gradedEssayCount = (int) $gradedEssayCounts->get($session->student_id, 0);
                                @endphp
                                <tr class="hover:bg-slate-50 transition-colors">
                                    
                                    <!-- NAMA SISWA -->
                                    <td class="px-4 py-3 font-semibold text-slate-800">
                                        {{ $session->student->user->name ?? 'Anonim' }}
                                        <div class="text-[10px] text-slate-400 font-normal mt-0.5">
                                            NIS: {{ $session->student_id }} | NISN: {{ $session->student->nisn ?? '-' }}
                                        </div>
                                    </td>

                                    <!-- WAKTU dan DURASI -->
                                    <td class="px-4 py-3 text-center text-xs">
                                        <div class="flex items-center justify-center gap-3 flex-wrap">
                                            <div class="text-slate-500">
                                                <span class="font-bold">Mulai:</span> {{ $session->started_at ? \Carbon\Carbon::parse($session->started_at)->format('H:i:s') : '-' }}
                                            </div>
                                            <div class="text-slate-500">
                                                <span class="font-bold">Selesai:</span> {{ $waktuSelesai ? \Carbon\Carbon::parse($waktuSelesai)->format('H:i:s') : '-' }}
                                            </div>

                                            @if($isFinished && $session->started_at && $waktuSelesai)
                                                @php
                                                    $durasiDetik = max(0, (int) \Carbon\Carbon::parse($session->started_at)->diffInSeconds(\Carbon\Carbon::parse($waktuSelesai)));
                                                    $durasiMenit = intdiv($durasiDetik, 60);
                                                    $sisaDetik = $durasiDetik % 60;
                                                @endphp
                                                <div class="inline-flex items-center gap-1 bg-slate-100 text-slate-600 px-2 py-0.5 rounded text-[10px] font-bold">
                                                    <svg class="h-3 w-3 text-slate-500" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                        <circle cx="12" cy="12" r="9"/>
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 7v5l3 3"/>
                                                    </svg>
                                                    <span>{{ $durasiMenit }}m {{ $sisaDetik }}d</span>
                                                </div>
                                            @endif
                                        </div>
                                    </td>

                                    <!-- STATUS dan PELANGGARAN -->
                                    <td class="px-4 py-3 text-center">
                                        <div class="flex items-center justify-center gap-2 flex-wrap">
                                            @if($session->retake_token_required)
                                                <span class="inline-flex items-center rounded-md bg-blue-100 px-2 py-0.5 text-[10px] font-bold text-blue-700">Menunggu Token</span>
                                            @elseif($session->status === 'selesai')
                                                <span class="inline-flex items-center rounded-md bg-emerald-100 px-2 py-0.5 text-[10px] font-bold text-emerald-700">Selesai</span>
                                            @elseif($session->status === 'keluar')
                                                <span class="inline-flex items-center rounded-md bg-rose-100 px-2 py-0.5 text-[10px] font-bold text-rose-700">Dikeluarkan</span>
                                            @else
                                                <span class="inline-flex items-center rounded-md bg-amber-100 px-2 py-0.5 text-[10px] font-bold text-amber-700">Berlangsung</span>
                                            @endif

                                            @if($session->violations_count > 0)
                                                <span class="inline-flex items-center gap-1 rounded-md bg-rose-100 px-2 py-0.5 text-[10px] font-bold text-rose-700">
                                                    <svg class="h-3 w-3 text-rose-600" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>
                                                    </svg>
                                                    <span>{{ $session->violations_count }} Pelanggaran</span>
                                                </span>
                                            @else
                                                <span class="inline-flex items-center rounded-md bg-slate-100 px-2 py-0.5 text-[10px] font-bold text-slate-500">
                                                    Aman (0 Pelanggaran)
                                                </span>
                                            @endif

                                            @if($essayQuestionCount > 0)
                                                @if($gradedEssayCount >= $essayQuestionCount)
                                                    <span class="inline-flex items-center rounded-md bg-emerald-100 px-2 py-0.5 text-[10px] font-bold text-emerald-700">
                                                        Esai dicek {{ $gradedEssayCount }}/{{ $essayQuestionCount }}
                                                    </span>
                                                @elseif($gradedEssayCount > 0)
                                                    <span class="inline-flex items-center rounded-md bg-amber-100 px-2 py-0.5 text-[10px] font-bold text-amber-700">
                                                        Esai sebagian dicek {{ $gradedEssayCount }}/{{ $essayQuestionCount }}
                                                    </span>
                                                @else
                                                    <span class="inline-flex items-center rounded-md bg-amber-100 px-2 py-0.5 text-[10px] font-bold text-amber-700">
                                                        Esai belum dicek 0/{{ $essayQuestionCount }}
                                                    </span>
                                                @endif
                                            @else
                                                <span class="inline-flex items-center rounded-md bg-slate-100 px-2 py-0.5 text-[10px] font-bold text-slate-500">
                                                    Tidak ada esai
                                                </span>
                                            @endif
                                        </div>
                                    </td>

                                    <!-- NILAI AKHIR dan STATUS REMEDIAL -->
                                    <td class="px-4 py-3 text-center">
                                        @if($session->retake_token_required)
                                            <div class="font-bold text-lg text-slate-400">-</div>
                                        @else
                                            <div class="font-bold text-lg {{ $finalScore >= $exam->pass_score ? 'text-[#123B60]' : 'text-rose-600' }}">
                                                {{ number_format($finalScore, 2) }}
                                            </div>
                                        @endif
                                        
                                        @if($isFinished)
                                            <div class="mt-1">
                                                @if($finalScore >= $exam->pass_score)
                                                    <span class="text-[10px] font-bold text-emerald-700 bg-emerald-50 px-2 py-0.5 rounded border border-emerald-200">
                                                        TUNTAS
                                                    </span>
                                                @else
                                                    <span class="text-[10px] font-bold text-rose-700 bg-rose-50 px-2 py-0.5 rounded border border-rose-200">
                                                        REMEDIAL
                                                    </span>
                                                @endif
                                            </div>
                                        @else
                                            <div class="mt-1 text-[10px] text-slate-400 font-semibold">-</div>
                                        @endif
                                    </td>

                                    <!-- AKSI -->
                                    <td class="px-4 py-3 text-center">
                                        <div class="mx-auto flex w-full max-w-44 flex-col gap-2">
                                            <a href="{{ route('guru.exams.session', $session->exam_session_id) }}"
                                               class="inline-flex min-h-10 w-full items-center justify-center rounded-lg bg-[#123B60] px-3 py-2 text-center text-[11px] font-bold leading-tight text-white transition-colors hover:bg-[#0B2B48]">
                                                Cek Detail Jawaban
                                            </a>
                                            <a href="{{ route('guru.exams.results.print-student', [$exam, $session]) }}"
                                               target="_self"
                                               class="inline-flex min-h-10 w-full items-center justify-center rounded-lg border border-slate-200 bg-white px-3 py-2 text-center text-[11px] font-bold leading-tight text-slate-700 transition-colors hover:bg-slate-50">
                                                Cetak Nilai Siswa
                                            </a>
                                            @if($isFinished && $exam->isOpen())
                                                <details class="w-full min-w-0 whitespace-normal text-left">
                                                    <summary class="flex min-h-10 w-full cursor-pointer items-center justify-center whitespace-normal break-words rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-center text-[11px] font-bold leading-tight text-amber-800">
                                                        Izinkan ujian ulang
                                                    </summary>
                                                    <form action="{{ route('guru.exams.allow-retake', $session->exam_session_id) }}" method="POST" class="mt-2 w-full min-w-0 max-w-full overflow-hidden whitespace-normal rounded-lg border border-slate-200 bg-white p-3" onsubmit="return confirm('Izinkan siswa mengulang ujian setelah memasukkan token? Jawaban tersimpan akan dipertahankan.');">
                                                        @csrf
                                                        <p class="mb-2 whitespace-normal break-words text-[10px] leading-relaxed text-slate-600">
                                                            Hanya untuk siswa ini. Jawaban tetap tersimpan; waktu dimulai setelah token valid. Strike sesi lama direset dan catatannya tetap ada di log audit.
                                                        </p>
                                                        <label for="retake-reason-{{ $session->exam_session_id }}" class="mb-1 block text-[10px] font-semibold text-slate-700">
                                                            Alasan persetujuan
                                                        </label>
                                                        <input id="retake-reason-{{ $session->exam_session_id }}" name="reason" type="text" minlength="5" maxlength="255" required
                                                               class="block w-full min-w-0 max-w-full rounded-md border-slate-300 text-xs shadow-sm focus:border-amber-500 focus:ring-amber-500"
                                                               placeholder="Contoh: pelanggaran terdeteksi keliru">
                                                        <button type="submit" class="mt-2 w-full rounded-md bg-amber-600 px-3 py-2 text-[11px] font-bold text-white transition hover:bg-amber-700">
                                                            Setujui ujian ulang
                                                        </button>
                                                    </form>
                                                </details>
                                            @endif
                                        </div>
                                    </td>
                                    
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5" class="px-4 py-12 text-center text-sm text-slate-500">
                                        <div class="flex flex-col items-center justify-center">
                                            <div class="mb-2 flex h-12 w-12 items-center justify-center rounded-2xl bg-slate-100 text-slate-400">
                                                <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M20 13V6a2 2 0 00-2-2H6a2 2 0 00-2 2v7m16 0v5a2 2 0 01-2 2H6a2 2 0 01-2-2v-5m16 0h-2.586a1 1 0 00-.707.293l-2.414 2.414a1 1 0 01-.707.293h-3.172a1 1 0 01-.707-.293l-2.414-2.414A1 1 0 006.586 13H4"/>
                                                </svg>
                                            </div>
                                            <span>Belum ada siswa yang mengerjakan ujian ini.</span>
                                        </div>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                <div class="grid grid-cols-1 gap-3 lg:grid-cols-2 xl:hidden">
                    @forelse($sessions as $session)
                        @php
                            $res = isset($examResultsView) ? $examResultsView->get($session->exam_session_id) : null;
                            $finalScore = $res ? (float) $res->final_score : 0;
                            $isFinished = in_array($session->status, ['selesai', 'keluar'], true)
                                && ! $session->retake_token_required;
                            $waktuSelesai = $session->finished_at ?? ($isFinished ? $session->updated_at : null);
                            $gradedEssayCount = (int) $gradedEssayCounts->get($session->student_id, 0);
                        @endphp
                        <article class="h-full min-w-0 rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
                            <div class="flex min-w-0 items-start justify-between gap-3">
                                <div class="min-w-0">
                                    <h4 class="break-words font-bold text-slate-800">
                                        {{ $session->student->user->name ?? 'Anonim' }}
                                    </h4>
                                    <p class="mt-1 break-all text-[11px] text-slate-500">
                                        NIS {{ $session->student_id }} <span class="text-slate-300">·</span>
                                        NISN {{ $session->student->nisn ?? '-' }}
                                    </p>
                                </div>
                                <div class="shrink-0 text-right">
                                    @if($session->retake_token_required)
                                        <div class="text-xl font-extrabold text-slate-400">-</div>
                                    @else
                                        <div class="text-xl font-extrabold {{ $finalScore >= $exam->pass_score ? 'text-[#123B60]' : 'text-rose-600' }}">
                                            {{ number_format($finalScore, 2) }}
                                        </div>
                                    @endif
                                    @if($isFinished)
                                        <span class="text-[10px] font-bold {{ $finalScore >= $exam->pass_score ? 'text-emerald-700' : 'text-rose-700' }}">
                                            {{ $finalScore >= $exam->pass_score ? 'TUNTAS' : 'REMEDIAL' }}
                                        </span>
                                    @else
                                        <span class="text-[10px] font-semibold text-slate-400">Belum final</span>
                                    @endif
                                </div>
                            </div>

                            <div class="mt-3 flex flex-wrap gap-1.5">
                                @if($session->retake_token_required)
                                    <span class="rounded-md bg-blue-100 px-2 py-1 text-[10px] font-bold text-blue-700">Menunggu token</span>
                                @elseif($session->status === 'selesai')
                                    <span class="rounded-md bg-emerald-100 px-2 py-1 text-[10px] font-bold text-emerald-700">Selesai</span>
                                @elseif($session->status === 'keluar')
                                    <span class="rounded-md bg-rose-100 px-2 py-1 text-[10px] font-bold text-rose-700">Dikeluarkan</span>
                                @else
                                    <span class="rounded-md bg-amber-100 px-2 py-1 text-[10px] font-bold text-amber-700">Berlangsung</span>
                                @endif

                                <span class="rounded-md px-2 py-1 text-[10px] font-bold {{ $session->violations_count > 0 ? 'bg-rose-100 text-rose-700' : 'bg-slate-100 text-slate-500' }}">
                                    {{ $session->violations_count }} pelanggaran
                                </span>

                                @if($essayQuestionCount > 0)
                                    <span class="rounded-md px-2 py-1 text-[10px] font-bold {{ $gradedEssayCount >= $essayQuestionCount ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-700' }}">
                                        Esai {{ $gradedEssayCount }}/{{ $essayQuestionCount }}
                                    </span>
                                @else
                                    <span class="rounded-md bg-slate-100 px-2 py-1 text-[10px] font-bold text-slate-500">Tanpa esai</span>
                                @endif
                            </div>

                            <dl class="mt-3 grid grid-cols-2 gap-3 rounded-lg bg-slate-50 p-3 text-xs">
                                <div class="min-w-0">
                                    <dt class="text-[10px] font-semibold uppercase tracking-wide text-slate-400">Mulai</dt>
                                    <dd class="mt-0.5 font-semibold text-slate-700">{{ $session->started_at ? \Carbon\Carbon::parse($session->started_at)->format('H:i:s') : '-' }}</dd>
                                </div>
                                <div class="min-w-0">
                                    <dt class="text-[10px] font-semibold uppercase tracking-wide text-slate-400">Selesai</dt>
                                    <dd class="mt-0.5 font-semibold text-slate-700">{{ $waktuSelesai ? \Carbon\Carbon::parse($waktuSelesai)->format('H:i:s') : '-' }}</dd>
                                </div>
                                @if($isFinished && $session->started_at && $waktuSelesai)
                                    <div class="col-span-2 border-t border-slate-200 pt-2">
                                        <dt class="text-[10px] font-semibold uppercase tracking-wide text-slate-400">Durasi</dt>
                                        <dd class="mt-0.5 font-semibold text-slate-700">
                                            @php
                                                $durasiDetik = max(0, (int) \Carbon\Carbon::parse($session->started_at)->diffInSeconds(\Carbon\Carbon::parse($waktuSelesai)));
                                            @endphp
                                            {{ intdiv($durasiDetik, 60) }} menit {{ $durasiDetik % 60 }} detik
                                        </dd>
                                    </div>
                                @endif
                            </dl>

                            <div class="mt-3 grid min-w-0 grid-cols-1 gap-2 lg:grid-cols-2">
                                <a href="{{ route('guru.exams.session', $session->exam_session_id) }}"
                                   class="inline-flex min-h-10 w-full items-center justify-center rounded-lg bg-[#123B60] px-3 py-2 text-center text-xs font-bold leading-tight text-white transition hover:bg-[#0B2B48]">
                                    Cek Detail Jawaban
                                </a>
                                <a href="{{ route('guru.exams.results.print-student', [$exam, $session]) }}"
                                   target="_self"
                                   class="inline-flex min-h-10 w-full items-center justify-center rounded-lg border border-slate-200 bg-white px-3 py-2 text-center text-xs font-bold leading-tight text-slate-700 transition hover:bg-slate-50">
                                    Cetak Nilai Siswa
                                </a>
                                @if($isFinished && $exam->isOpen())
                                    <details class="min-w-0 w-full whitespace-normal">
                                        <summary class="flex min-h-10 w-full cursor-pointer items-center justify-center whitespace-normal break-words rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-center text-xs font-bold leading-tight text-amber-800">
                                            Izinkan ujian ulang
                                        </summary>
                                        <form action="{{ route('guru.exams.allow-retake', $session->exam_session_id) }}" method="POST" class="mt-2 w-full min-w-0 max-w-full overflow-hidden whitespace-normal rounded-lg border border-slate-200 bg-white p-3" onsubmit="return confirm('Izinkan siswa mengulang ujian setelah memasukkan token? Jawaban tersimpan akan dipertahankan.');">
                                            @csrf
                                            <p class="mb-2 whitespace-normal break-words text-[11px] leading-relaxed text-slate-600">
                                                Jawaban tetap tersimpan; waktu dimulai setelah token valid. Strike sesi lama direset dan catatannya tetap ada di log audit.
                                            </p>
                                            <label for="retake-reason-mobile-{{ $session->exam_session_id }}" class="mb-1 block text-[11px] font-semibold text-slate-700">
                                                Alasan persetujuan
                                            </label>
                                            <input id="retake-reason-mobile-{{ $session->exam_session_id }}" name="reason" type="text" minlength="5" maxlength="255" required
                                                   class="block w-full min-w-0 rounded-md border-slate-300 text-xs shadow-sm focus:border-amber-500 focus:ring-amber-500"
                                                   placeholder="Contoh: deteksi pelanggaran keliru">
                                            <button type="submit" class="mt-2 min-h-10 w-full rounded-md bg-amber-600 px-3 py-2 text-xs font-bold text-white transition hover:bg-amber-700">
                                                Setujui ujian ulang
                                            </button>
                                        </form>
                                    </details>
                                @endif
                            </div>
                        </article>
                    @empty
                        <div class="rounded-xl border border-dashed border-slate-300 bg-slate-50 px-4 py-10 text-center text-sm text-slate-500">
                            Belum ada siswa yang mengerjakan ujian ini.
                        </div>
                    @endforelse
                </div>
            </div>

        </div>
    </div>

    <iframe id="class-results-print-frame"
            title="Pratinjau cetak rekap kelas"
            aria-hidden="true"
            tabindex="-1"
            style="position: fixed; left: -10000px; top: 0; width: 1200px; height: 800px; border: 0;"></iframe>

    <script>
        (() => {
            const button = document.getElementById('print-class-results');
            const frame = document.getElementById('class-results-print-frame');
            const buttonLabel = button.textContent.trim();

            const printReport = () => {
                const printWindow = frame.contentWindow;
                const printDocument = frame.contentDocument;

                if (!printWindow || !printDocument || !printDocument.getElementById('print-report')) {
                    alert('Rekap kelas tidak dapat dimuat. Silakan muat ulang halaman dan coba lagi.');
                    return;
                }

                try {
                    printWindow.focus();
                    printWindow.print();
                } catch (error) {
                    console.error('Gagal membuka dialog cetak rekap kelas.', error);
                    alert('Dialog cetak tidak dapat dibuka. Silakan coba lagi.');
                }
            };

            const handleFrameLoad = () => {
                if (frame.contentWindow && frame.contentWindow.location.href === 'about:blank') {
                    frame.addEventListener('load', handleFrameLoad, { once: true });
                    return;
                }

                button.disabled = false;
                button.textContent = buttonLabel;

                if (!frame.contentDocument || !frame.contentDocument.getElementById('print-report')) {
                    alert('Rekap kelas tidak dapat dimuat. Silakan muat ulang halaman dan coba lagi.');
                    return;
                }

                frame.dataset.ready = 'true';
                printReport();
            };

            button.addEventListener('click', () => {
                if (frame.dataset.ready === 'true') {
                    printReport();
                    return;
                }

                button.disabled = true;
                button.textContent = 'Menyiapkan rekap...';

                frame.addEventListener('load', handleFrameLoad, { once: true });

                frame.addEventListener('error', () => {
                    button.disabled = false;
                    button.textContent = buttonLabel;
                    alert('Gagal memuat rekap kelas. Silakan coba lagi.');
                }, { once: true });

                frame.src = button.dataset.printUrl;
            });
        })();
    </script>
</x-app-layout>