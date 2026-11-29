@extends('layouts.admin')

@section('title', 'Monitoring Kelas - Portal Akademik')

@section('content')

@php
    $gradeGroups = [
        '10' => [
            'title' => 'Kelas 10 (X)',
            'items' => $classes->filter(fn ($c) => preg_match('/^(10|X)(?![I])(\b|\s|-|_)/i', trim($c->name))),
        ],
        '11' => [
            'title' => 'Kelas 11 (XI)',
            'items' => $classes->filter(fn ($c) => preg_match('/^(11|XI)(?![I])(\b|\s|-|_)/i', trim($c->name))),
        ],
        '12' => [
            'title' => 'Kelas 12 (XII)',
            'items' => $classes->filter(fn ($c) => preg_match('/^(12|XII)(\b|\s|-|_)/i', trim($c->name))),
        ],
    ];
@endphp

<div class="theme-portal rounded-4 shadow-sm">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-4 p-4 border-bottom">
        <div>
            <div class="text-uppercase tracking-wide text-accent fw-bold small mb-1">Pengawasan Ujian</div>
            <h2 class="fw-bold mb-1 text-dark">Monitoring Ujian</h2>
            <p class="text-muted-portal mb-0">Pantau ujian aktif atau pilih kelas untuk melihat daftar ujian lainnya.</p>
        </div>
    </div>

    <div class="p-4 pt-0">
        <div class="portal-card overflow-hidden mb-4">
            <div class="card-header-portal exam-card-header d-flex align-items-center gap-3">
                <span class="exam-section-icon"><i class="bi bi-display" aria-hidden="true"></i></span>
                <h5 class="fw-bold mb-0 text-dark">Ujian Aktif</h5>
                <span class="badge bg-success-subtle text-success rounded-pill ms-auto">{{ $activeExams->count() }} Aktif</span>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle custom-table mb-0">
                    <thead class="text-muted-portal small border-bottom border-secondary bg-light">
                        <tr>
                                <th class="ps-4">Ujian</th>
                                <th>Token</th>
                                <th class="text-end pe-4">Aksi</th>
                        </tr>
                    </thead>
                    @if($activeExams->isEmpty())
                        <tbody>
                                <tr>
                                    <td colspan="3" class="text-center py-4 text-muted-portal">
                                        Tidak ada ujian yang sedang aktif.
                                    </td>
                                </tr>
                        </tbody>
                    @else
                        <tbody>
                                @foreach($activeExams as $exam)
                                    @if($loop->iteration === 6)
                        </tbody>
                        <tbody class="collapse monitoring-extra-exam-rows" id="monitoring-extra-exam-rows">
                                    @endif
                                    <tr>
                                        <td class="ps-4">
                                            <div class="fw-semibold text-dark">{{ $exam->exam_title }}</div>
                                            <small class="text-muted-portal">
                                                {{ $exam->class_name }} · {{ $exam->subject_name }}
                                            </small>
                                        </td>
                                        <td>
                                            @if(!config('exam.token_enabled'))
                                                <span class="text-muted-portal small">Token dinonaktifkan</span>
                                            @elseif($exam->token)
                                                <code class="font-monospace fw-bold text-primary">{{ $exam->token }}</code>
                                                @if($exam->token_expires_at ?? false)
                                                    <small class="d-block text-muted-portal">
                                                        Berlaku sampai {{ $exam->token_expires_at->format('H:i:s') }}
                                                    </small>
                                                @endif
                                            @else
                                                <span class="text-muted-portal small">Token belum tersedia</span>
                                            @endif
                                        </td>
                                        <td class="text-end pe-4">
                                            <a href="{{ route('admin.monitoring.show', $exam->id) }}" class="btn btn-sm btn-portal-primary">
                                                Detail
                                            </a>
                                        </td>
                                    </tr>
                                @endforeach
                        </tbody>
                    @endif
                </table>
            </div>
            @if($activeExams->count() > 5)
                <div class="exam-list-footer">
                    <button type="button"
                            class="exam-list-toggle"
                            data-bs-toggle="collapse"
                            data-bs-target="#monitoring-extra-exam-rows"
                            aria-expanded="false"
                            aria-controls="monitoring-extra-exam-rows">
                        <span class="exam-list-more">Lihat semua ({{ $activeExams->count() }})</span>
                        <span class="exam-list-less">Tampilkan lebih sedikit</span>
                        <i class="bi bi-chevron-down" aria-hidden="true"></i>
                    </button>
                </div>
            @endif
        </div>

        <div class="mb-3">
            <h5 class="fw-bold text-dark mb-1">Pilih Kelas</h5>
            <p class="text-muted-portal small mb-0">Lihat daftar ujian lain berdasarkan kelas.</p>
        </div>

        @if($classes->isEmpty())
            <div class="text-center py-5 text-muted-portal portal-card p-4 bg-white">
                Belum ada data kelas yang terdaftar.
            </div>
        @else
            <div class="row g-4 align-items-start">
                @foreach($gradeGroups as $gradeKey => $group)
                    <div class="col-12 col-lg-4">
                        {{-- Header Kolom Tingkat Kelas --}}
                        <div class="d-flex align-items-center justify-content-between mb-3 pb-2 border-bottom">
                            <div class="d-flex align-items-center gap-2">
                                <span class="grade-indicator"></span>
                                <h5 class="fw-bold text-dark mb-0">{{ $group['title'] }}</h5>
                            </div>
                            <span class="badge bg-primary-subtle text-primary border border-primary-subtle rounded-pill px-2.5 py-1">
                                {{ $group['items']->count() }} Kelas
                            </span>
                        </div>

                        {{-- Daftar Kartu Kelas Menurun ke Bawah --}}
                        <div class="d-flex flex-column gap-3">
                            @forelse($group['items'] as $class)
                                <a href="{{ route('admin.monitoring.class.exams', $class->class_id) }}" class="text-decoration-none">
                                    <div class="card border shadow-sm rounded-4 p-4 bg-white class-box-card transition-all">
                                        <div class="d-flex align-items-center justify-content-between mb-3">
                                            <div class="bg-primary-subtle text-primary p-3 rounded-3 fw-bold fs-5">
                                                <i class="bi bi-building"></i>
                                            </div>
                                            <span class="badge bg-light text-dark border px-2 py-1">
                                                {{ $class->students_count ?? 0 }} Siswa
                                            </span>
                                        </div>

                                        <h4 class="fw-bold text-dark mb-1">{{ $class->name }}</h4>
                                        <p class="text-muted-portal small mb-3">Tahun Ajaran: {{ $class->academic_year }}</p>

                                        <div class="d-flex align-items-center text-accent fw-semibold small pt-2 border-top">
                                            <span>Buka Daftar Ujian</span>
                                            <i class="bi bi-arrow-right ms-auto"></i>
                                        </div>
                                    </div>
                                </a>
                            @empty
                                <div class="text-center py-4 text-muted-portal portal-card p-3 bg-white small">
                                    Tidak ada kelas pada tingkat {{ $group['title'] }}.
                                </div>
                            @endforelse
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </div>
</div>

<style>
    .theme-portal { background: #ffffff; color: #1e293b; min-height: 80vh; border: 1px solid #e2e8f0; }
    .text-accent { color: #4f46e5 !important; }
    .text-muted-portal { color: #64748b !important; }
    .portal-card { background: #ffffff; border: 1px solid #e2e8f0; border-radius: 12px; }
    .card-header-portal { padding: 1rem 1.25rem; border-bottom: 1px solid #e2e8f0; background: #f8fafc; }
    .exam-card-header { padding: 1.1rem 1.5rem; }
    .exam-section-icon { width: 36px; height: 36px; display: inline-flex; align-items: center; justify-content: center; flex: 0 0 36px; border-radius: 10px; background: #eef2ff; color: #4f46e5; font-size: 1rem; }
    .exam-list-toggle .exam-list-less { display: none; }
    .exam-list-toggle[aria-expanded="true"] .exam-list-more { display: none; }
    .exam-list-toggle[aria-expanded="true"] .exam-list-less { display: inline; }
    .exam-list-toggle i { transition: transform .2s ease; }
    .exam-list-toggle[aria-expanded="true"] i { transform: rotate(180deg); }
    .exam-list-footer { display: flex; justify-content: center; padding: .85rem 1rem; border-top: 1px solid #e2e8f0; background: #f8fafc; }
    .exam-list-toggle { display: inline-flex; align-items: center; justify-content: center; gap: .5rem; min-width: 220px; padding: .55rem 1rem; border: 1px solid #c7d2fe; border-radius: 999px; background: #ffffff; color: #4338ca; font-size: .875rem; font-weight: 600; transition: background-color .2s ease, box-shadow .2s ease, border-color .2s ease; }
    .exam-list-toggle:hover { border-color: #a5b4fc; background: #eef2ff; box-shadow: 0 2px 6px rgba(79, 70, 229, .12); }
    .exam-list-toggle:focus-visible { outline: 2px solid #4f46e5; outline-offset: 3px; }
    .monitoring-extra-exam-rows.collapse.show { display: table-row-group; }
    .grade-indicator { width: 4px; height: 18px; border-radius: 999px; background-color: #4f46e5; display: inline-block; }
    .class-box-card:hover { transform: translateY(-3px); border-color: #4f46e5 !important; box-shadow: 0 .5rem 1rem rgba(79, 70, 229, 0.15) !important; }
    .transition-all { transition: all 0.2s ease-in-out; }
</style>

@endsection