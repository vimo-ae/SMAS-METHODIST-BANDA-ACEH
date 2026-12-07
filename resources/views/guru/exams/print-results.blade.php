<x-app-layout>
    <style>
        @page {
            size: A4 landscape;
            margin: 12mm;
        }

        @media print {
            body * {
                visibility: hidden;
            }

            #print-report,
            #print-report * {
                visibility: visible;
            }

            #print-report {
                position: absolute;
                inset: 0;
                width: 100%;
                padding: 0;
                color: #111827;
            }

            .no-print {
                display: none !important;
            }

            .report-table tr {
                break-inside: avoid;
            }
        }
    </style>

    <div class="mx-auto max-w-5xl space-y-5 py-5">
        <div class="no-print flex flex-wrap items-center justify-between gap-3">
            <a href="{{ route('guru.exams.results', $exam) }}" target="_self"
               class="rounded-xl border border-slate-200 bg-white px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">
                Kembali ke Hasil Ujian
            </a>
            <button type="button"
                    onclick="window.print()"
                    class="rounded-xl bg-[#123B60] px-4 py-2 text-sm font-bold text-white hover:bg-[#0B2B48]">
                Cetak
            </button>
        </div>

        <main id="print-report" class="rounded-xl bg-white p-8 text-slate-900 shadow-sm">
            <header class="border-b-2 border-slate-800 pb-4 text-center">
                <p class="text-sm font-bold uppercase tracking-[.15em]">SMAS Methodist Banda Aceh</p>
                <h1 class="mt-2 text-2xl font-black">
                    {{ $isIndividual ? 'Rekap Nilai Siswa' : 'Rekap Nilai Ujian' }}
                </h1>
                <p class="mt-1 text-base font-semibold">{{ $exam->title }}</p>
            </header>

            <dl class="mt-5 grid grid-cols-2 gap-x-8 gap-y-2 text-sm md:grid-cols-5">
                <div>
                    <dt class="text-slate-500">Kelas</dt>
                    <dd class="font-bold">{{ $exam->classSubjectTeacher?->schoolClass?->name ?? '-' }}</dd>
                </div>
                <div>
                    <dt class="text-slate-500">Mata Pelajaran</dt>
                    <dd class="font-bold">{{ $exam->classSubjectTeacher?->subject?->name ?? '-' }}</dd>
                </div>
                <div>
                    <dt class="text-slate-500">Jenis Ujian</dt>
                    <dd class="font-bold">{{ strtoupper($exam->exam_type) }}</dd>
                </div>
                <div>
                    <dt class="text-slate-500">KKM</dt>
                    <dd class="font-bold">{{ number_format((float) $exam->pass_score, 2) }}</dd>
                </div>
                <div>
                    <dt class="text-slate-500">Guru Pengampu</dt>
                    <dd class="font-bold">{{ $exam->classSubjectTeacher?->teacher?->user?->name ?? '-' }}</dd>
                </div>
            </dl>

            <hr class="my-5 border-t-2 border-slate-800">

            @if ($isIndividual && $reports->isNotEmpty())
                @php($report = $reports->first())
                <section class="mt-8 rounded-xl border border-slate-300 p-5">
                    <dl class="grid grid-cols-2 gap-x-8 gap-y-4 text-sm">
                        <div>
                            <dt class="text-slate-500">Nama Siswa</dt>
                            <dd class="font-bold">{{ $report['student']?->user?->name ?? 'Anonim' }}</dd>
                        </div>
                        <div>
                            <dt class="text-slate-500">NIS / NISN</dt>
                            <dd class="font-bold">{{ $report['session']->student_id }} / {{ $report['student']?->nisn ?? '-' }}</dd>
                        </div>
                        <div>
                            <dt class="text-slate-500">Status Ujian</dt>
                            <dd class="font-bold">{{ $report['status'] }}</dd>
                        </div>
                        <div>
                            <dt class="text-slate-500">Waktu Selesai</dt>
                            <dd class="font-bold">
                                {{ $report['finished_at'] ? \Carbon\Carbon::parse($report['finished_at'])->format('d-m-Y H:i') : '-' }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-slate-500">{{ $report['score_label'] }}</dt>
                            <dd class="text-2xl font-black">
                                {{ $report['score'] === null ? '-' : number_format($report['score'], 2) }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-slate-500">Keterangan</dt>
                            <dd class="font-bold">{{ $report['grade_status'] }}</dd>
                        </div>
                    </dl>
                </section>
            @else
                <div class="mt-6 overflow-hidden rounded-xl border border-slate-300">
                    <table class="report-table w-full border-collapse text-left text-sm">
                        <thead class="bg-slate-100 text-xs uppercase text-slate-700">
                            <tr>
                                <th class="border-b border-slate-300 px-3 py-2">No.</th>
                                <th class="border-b border-slate-300 px-3 py-2">NIS</th>
                                <th class="border-b border-slate-300 px-3 py-2">Nama Siswa</th>
                                <th class="border-b border-slate-300 px-3 py-2">Status Ujian</th>
                                <th class="border-b border-slate-300 px-3 py-2 text-right">Nilai</th>
                                <th class="border-b border-slate-300 px-3 py-2">Keterangan</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($reports as $report)
                                <tr>
                                    <td class="border-b border-slate-200 px-3 py-2">{{ $loop->iteration }}</td>
                                    <td class="border-b border-slate-200 px-3 py-2">{{ $report['session']->student_id }}</td>
                                    <td class="border-b border-slate-200 px-3 py-2 font-semibold">
                                        {{ $report['student']?->user?->name ?? 'Anonim' }}
                                    </td>
                                    <td class="border-b border-slate-200 px-3 py-2">{{ $report['status'] }}</td>
                                    <td class="border-b border-slate-200 px-3 py-2 text-right font-bold">
                                        {{ $report['score'] === null ? '-' : number_format($report['score'], 2) }}
                                        @if ($report['score'] !== null && $report['score_label'] === 'Sementara')
                                            <span class="block text-xs font-normal text-slate-500">Sementara</span>
                                        @endif
                                    </td>
                                    <td class="border-b border-slate-200 px-3 py-2">{{ $report['grade_status'] }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" class="px-3 py-8 text-center text-slate-500">
                                        Belum ada sesi ujian untuk direkap.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            @endif

            <footer class="mt-8 flex justify-end text-right text-sm">
                <div>
                    <p>Banda Aceh, {{ $printedAt->format('d-m-Y') }}</p>
                    <p class="mt-12 font-semibold">Guru Pengampu</p>
                </div>
            </footer>
        </main>
    </div>
</x-app-layout>
