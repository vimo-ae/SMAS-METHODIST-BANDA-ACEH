@extends('layouts.admin')

@section('title', 'Dashboard Admin - Portal Akademik')

@section('content')

@php
    // Variabel dummy fallback jika data belum dikirim dari Controller
    $stats = $stats ?? ['Total Siswa' => 0, 'Total Guru' => 0, 'Total Kelas' => 0];
    $examMonitors = $examMonitors ?? collect();
    $recentAnnouncements = $recentAnnouncements ?? collect();
    $classes = $classes ?? collect();
@endphp

{{-- WRAPPER TEMA TERANG --}}
<div class="theme-portal rounded-4 shadow-sm">

    {{-- HEADER DASHBOARD --}}
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-4 p-4 border-bottom">
        <div>
            <div class="text-uppercase tracking-wide text-accent fw-bold small mb-1">Sistem Pembelajaran Sekolah</div>
            <h2 class="fw-bold mb-1 text-dark">Portal Admin Akademik</h2>
            <p class="text-muted-portal mb-0">
                Selamat datang, {{ auth()->user()->name ?? 'Administrator' }}. Pantau dan kelola seluruh aktivitas belajar mengajar.
            </p>
        </div>
        <div class="portal-badge px-3 py-2 rounded-3">
            <i class="bi bi-calendar3 me-2"></i>
            {{ now()->translatedFormat('l, d F Y') }}
        </div>
    </div>

    <div class="p-4 pt-0">

        {{-- STATISTIK UTAMA --}}
        <div class="row g-3 mb-4">
            {{-- Total Siswa --}}
            <div class="col-12 col-sm-4">
                <div class="portal-card h-100 p-3">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <div class="text-muted-portal small text-uppercase">Total Siswa</div>
                        <div class="icon-box text-info"><i class="bi bi-people-fill"></i></div>
                    </div>
                    <h3 class="fw-bold text-dark mb-0">{{ number_format($stats['Total Siswa'] ?? 0) }}</h3>
                </div>
            </div>
            
            {{-- Total Guru --}}
            <div class="col-12 col-sm-4">
                <div class="portal-card h-100 p-3">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <div class="text-muted-portal small text-uppercase">Data Guru</div>
                        <div class="icon-box text-success"><i class="bi bi-person-workspace"></i></div>
                    </div>
                    <h3 class="fw-bold text-dark mb-0">{{ number_format($stats['Total Guru'] ?? 0) }}</h3>
                </div>
            </div>

            {{-- Total Kelas --}}
            <div class="col-12 col-sm-4">
                <div class="portal-card h-100 p-3">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <div class="text-muted-portal small text-uppercase">Total Kelas</div>
                        <div class="icon-box text-warning"><i class="bi bi-building"></i></div>
                    </div>
                    <h3 class="fw-bold text-dark mb-0">{{ number_format($stats['Total Kelas'] ?? 0) }}</h3>
                </div>
            </div>
        </div>


        <div class="row g-4">
            {{-- KOLOM KIRI (KONTEN UTAMA: UJIAN dan PENGUMUMAN) --}}
            <div class="col-lg-7">
                
                {{-- MONITORING SESI UJIAN --}}
                <div class="portal-card mb-4">
                    <div class="card-header-portal exam-card-header d-flex justify-content-between align-items-center flex-wrap gap-3">
                        <div class="d-flex align-items-center gap-3">
                            <span class="exam-section-icon"><i class="bi bi-display" aria-hidden="true"></i></span>
                            <h5 class="fw-bold mb-0 text-dark">Ujian Aktif</h5>
                            <span class="badge bg-success-subtle text-success rounded-pill">{{ $examMonitors->count() }} Aktif</span>
                        </div>
                        <a href="{{ route('admin.monitoring.index') }}" class="small text-accent text-decoration-none">
                            Lihat Semua
                        </a>
                    </div>
                    <div class="p-3">
                        <div class="table-responsive">
                            <table class="table table-hover table-borderless align-middle custom-table">
                                <thead class="text-muted-portal small border-bottom border-secondary">
                                    <tr>
                                        <th>Ujian</th>
                                        <th>Token</th>
                                    </tr>
                                </thead>
                                @if($examMonitors->isEmpty())
                                    <tbody>
                                        <tr>
                                            <td colspan="2" class="text-center py-4 text-muted-portal">
                                                Tidak ada ujian yang sedang aktif.
                                            </td>
                                        </tr>
                                    </tbody>
                                @else
                                    <tbody>
                                        @foreach($examMonitors as $exam)
                                            @if($loop->iteration === 6)
                                    </tbody>
                                    <tbody class="collapse dashboard-extra-exam-rows" id="dashboard-extra-exam-rows">
                                            @endif
                                            <tr>
                                                <td>
                                                    <div class="fw-semibold text-dark">{{ $exam->title }}</div>
                                                    <small class="text-muted-portal">
                                                        {{ $exam->class_name }} · {{ $exam->subject_name ?? 'Mata Pelajaran' }}
                                                    </small>
                                                </td>
                                                <td>
                                                    @if(!config('exam.token_enabled'))
                                                        <span class="text-muted-portal small">Token dinonaktifkan</span>
                                                    @elseif($exam->token)
                                                        <code class="font-monospace fw-bold">{{ $exam->token }}</code>
                                                    @else
                                                        <span class="text-muted-portal small">Token belum tersedia</span>
                                                    @endif
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                @endif
                            </table>
                        </div>
                        @if($examMonitors->count() > 5)
                            <div class="exam-list-footer">
                                <button type="button"
                                        class="exam-list-toggle"
                                        data-bs-toggle="collapse"
                                        data-bs-target="#dashboard-extra-exam-rows"
                                        aria-expanded="false"
                                        aria-controls="dashboard-extra-exam-rows">
                                    <span class="exam-list-more">Lihat semua ({{ $examMonitors->count() }})</span>
                                    <span class="exam-list-less">Tampilkan lebih sedikit</span>
                                    <i class="bi bi-chevron-down" aria-hidden="true"></i>
                                </button>
                            </div>
                        @endif
                    </div>
                </div>

                {{-- PENGUMUMAN --}}
                <div class="portal-card">
                    <div class="card-header-portal d-flex justify-content-between align-items-center">
                        <h5 class="fw-bold mb-0 text-dark"><i class="bi bi-megaphone text-accent me-2"></i> Papan Pengumuman</h5>
                        <a href="{{ route('admin.announcements.index') }}" class="small text-accent text-decoration-none">Kelola Semua</a>
                    </div>
                    <div class="p-0">
                        @forelse($recentAnnouncements as $announcement)
                            <div class="p-3 border-bottom border-secondary">
                                <div class="d-flex justify-content-between">
                                    <h6 class="fw-bold text-dark mb-1">
                                        <a href="{{ route('admin.announcements.show', $announcement->announcement_id) }}" class="text-dark text-decoration-none">
                                            {{ $announcement->title }}
                                        </a>
                                    </h6>
                                    <small class="text-muted-portal">{{ $announcement->created_at?->format('d M Y') ?? '-' }}</small>
                                </div>
                                <p class="text-muted-portal small mb-0">{{ \Illuminate\Support\Str::limit($announcement->content, 100) }}</p>
                            </div>
                        @empty
                            <div class="p-4 text-center text-muted-portal">
                                Belum ada pengumuman terbaru.
                            </div>
                        @endforelse
                    </div>
                </div>

            </div>

            {{-- KOLOM KANAN (MANAJEMEN SISTEM dan LOG AKTIVITAS NILAI) --}}
            <div class="col-lg-5">
                
                {{-- NAVIGASI MANAJEMEN UTAMA --}}
                <div class="portal-card mb-4">
                    <div class="card-header-portal">
                        <h5 class="fw-bold mb-0 text-dark"><i class="bi bi-grid-1x2 text-accent me-2"></i> Manajemen Sistem</h5>
                    </div>
                    <div class="p-3 d-flex flex-column gap-2">
                        
                        <a href="{{ Route::has('admin.students.index') ? route('admin.students.index') : '#' }}" class="action-btn">
                            <div class="icon-wrapper bg-primary-subtle text-primary"><i class="bi bi-people-fill"></i></div>
                            <div class="flex-grow-1">
                                <div class="fw-semibold text-dark">Data Siswa dan Akun</div>
                                <div class="text-muted-portal small">Kelola data dan akun siswa</div>
                            </div>
                            <i class="bi bi-chevron-right text-muted-portal"></i>
                        </a>

                        <a href="{{ Route::has('admin.teachers.index') ? route('admin.teachers.index') : '#' }}" class="action-btn">
                            <div class="icon-wrapper bg-success-subtle text-success"><i class="bi bi-person-workspace"></i></div>
                            <div class="flex-grow-1">
                                <div class="fw-semibold text-dark">Data Guru dan Akun</div>
                                <div class="text-muted-portal small">Kelola data dan akun pengajar</div>
                            </div>
                            <i class="bi bi-chevron-right text-muted-portal"></i>
                        </a>

                        <a href="{{ Route::has('admin.cst.index') ? route('admin.cst.index') : '#' }}" class="action-btn">
                            <div class="icon-wrapper bg-warning-subtle text-warning"><i class="bi bi-building"></i></div>
                            <div class="flex-grow-1">
                                <div class="fw-semibold text-dark">Manajemen Kelas</div>
                                <div class="text-muted-portal small">Kelola ruangan kelas siswa</div>
                            </div>
                            <i class="bi bi-chevron-right text-muted-portal"></i>
                        </a>

                        <a href="{{ Route::has('admin.enrollments.index') ? route('admin.enrollments.index') : '#' }}" class="action-btn">
                            <div class="icon-wrapper bg-info-subtle text-info"><i class="bi bi-journal-bookmark-fill"></i></div>
                            <div class="flex-grow-1">
                                <div class="fw-semibold text-dark">Enrollment Siswa</div>
                                <div class="text-muted-portal small">Pendaftaran ke kelas mapel</div>
                            </div>
                            <i class="bi bi-chevron-right text-muted-portal"></i>
                        </a>

                        <a href="{{ route('admin.announcements.create') }}" class="action-btn">
                            <div class="icon-wrapper bg-danger-subtle text-danger"><i class="bi bi-megaphone-fill"></i></div>
                            <div class="flex-grow-1">
                                <div class="fw-semibold text-dark">Buat Pengumuman</div>
                                <div class="text-muted-portal small">Kirim info ke guru dan siswa</div>
                            </div>
                            <i class="bi bi-chevron-right text-muted-portal"></i>
                        </a>

                        <a href="{{ route('admin.profile.index') }}" class="action-btn">
                            <div class="icon-wrapper" style="background: #e0e7ff; color: #4338ca;"><i class="bi bi-person-gear"></i></div>
                            <div class="flex-grow-1">
                                <div class="fw-semibold text-dark">Profil dan Keamanan Akun</div>
                                <div class="text-muted-portal small">Kelola data profil admin dan kata sandi</div>
                            </div>
                            <i class="bi bi-chevron-right text-muted-portal"></i>
                        </a>

                    </div>
                </div>

              {{-- LOG AKTIVITAS SISTEM (SEMUA TABEL) --}}
                <div class="portal-card">
                    <div class="card-header-portal d-flex justify-content-between align-items-center">
                        <div>
                            <h5 class="fw-bold mb-0 text-dark">
                                <i class="bi bi-clock-history text-accent me-2"></i> Log Aktivitas Terbaru
                            </h5>
                            <small class="text-muted-portal" style="font-size: 0.75rem;">
                                Perubahan data lintas tabel sistem
                            </small>
                        </div>
                        <a href="{{ Route::has('admin.activity-logs.index') ? route('admin.activity-logs.index') : '#' }}" class="small text-accent text-decoration-none fw-semibold">
                            Lihat Semua
                        </a>
                    </div>

                    <div class="p-0">
                        @forelse($recentActivityLogs ?? collect() as $log)
                            @php
                                $actionUpper = strtoupper((string) ($log->action ?? ''));
                                $badge = match(true) {
                                    $actionUpper === 'INSERT'               => 'bg-success-subtle text-success border border-success-subtle',
                                    str_starts_with($actionUpper, 'UPDATE') => 'bg-warning-subtle text-warning-emphasis border border-warning-subtle',
                                    default                                 => 'bg-danger-subtle text-danger border border-danger-subtle',
                                };
                                $actionLabel = match($actionUpper) {
                                    'UPDATE_BEFORE' => 'Update (Sebelum)',
                                    'UPDATE_AFTER'  => 'Update (Sesudah)',
                                    'UPDATE'        => 'Update',
                                    'INSERT'        => 'Insert',
                                    'DELETE'        => 'Delete',
                                    default         => $actionUpper,
                                };
                            @endphp
                            <div class="p-3 border-bottom border-secondary position-relative log-item-hover">
                                <div class="d-flex justify-content-between align-items-center gap-2 mb-1">
                                    <div class="d-flex align-items-center gap-2 flex-wrap">
                                        <span class="badge {{ $badge }} rounded-pill px-2.5 py-1 fw-semibold" style="font-size: 0.68rem;">
                                            {{ $actionLabel }}
                                        </span>
                                        <span class="fw-bold text-dark small">
                                            {{ $log->table_label }}
                                        </span>
                                        <code class="small px-1.5 py-0.5 rounded" style="background:#f8fafc; color:#4f46e5; border:1px solid #e2e8f0; font-size:0.7rem;">
                                            {{ $log->table }}
                                        </code>
                                    </div>
                                    <small class="text-muted-portal font-monospace text-nowrap" style="font-size: 0.73rem;">
                                        #{{ $log->log_id }} &middot; {{ $log->logged_at ? \Carbon\Carbon::parse($log->logged_at)->format('d M, H:i') : '-' }}
                                    </small>
                                </div>

                                @if(!empty($log->summary))
                                    <div class="text-muted-portal mb-1 text-truncate" style="font-size: 0.76rem;">
                                        {{ $log->summary }}
                                    </div>
                                @endif

                                <div class="d-flex justify-content-between align-items-center" style="font-size: 0.76rem;">
                                    <span class="text-muted-portal">
                                        <i class="bi bi-person me-1"></i>{{ $log->actor_name }}
                                    </span>

                                    @if(Route::has('admin.activity-logs.show'))
                                        <a href="{{ route('admin.activity-logs.show', [$log->table, $log->log_id]) }}" class="small text-accent text-decoration-none fw-semibold stretched-link">
                                            Detail <i class="bi bi-chevron-right" style="font-size: 0.7rem;"></i>
                                        </a>
                                    @endif
                                </div>
                            </div>
                        @empty
                            <div class="p-4 text-center text-muted-portal small">
                                <i class="bi bi-inbox fs-5 d-block mb-1"></i>
                                Belum ada aktivitas perubahan data terbaru.
                            </div>
                        @endforelse
                    </div>
                </div>

    </div>
</div>

{{-- CSS KHUSUS TEMA PORTAL (TERANG) --}}
<style>
    /* Basis Tema */
    .theme-portal {
        background: #ffffff;
        color: #1e293b;
        min-height: 80vh;
        border: 1px solid #e2e8f0;
        font-family: 'Segoe UI', system-ui, -apple-system, sans-serif;
    }

    /* Warna Kustom Teks */
    .text-accent {
        color: #4f46e5 !important;
    }
    .text-muted-portal {
        color: #64748b !important;
    }
    .border-secondary {
        border-color: #e2e8f0 !important;
    }

    /* Komponen Card */
    .portal-card {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 12px;
        box-shadow: 0 1px 2px rgba(15, 23, 42, 0.04);
        transition: transform 0.2s;
    }
    .card-header-portal {
        padding: 1rem 1.25rem;
        border-bottom: 1px solid #e2e8f0;
        background: #f8fafc;
        border-radius: 12px 12px 0 0;
    }
    .exam-card-header { padding: 1.1rem 1.5rem; }
    .exam-section-icon {
        width: 36px;
        height: 36px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        flex: 0 0 36px;
        border-radius: 10px;
        background: #eef2ff;
        color: #4f46e5;
        font-size: 1rem;
    }
    .exam-list-toggle .exam-list-less { display: none; }
    .exam-list-toggle[aria-expanded="true"] .exam-list-more { display: none; }
    .exam-list-toggle[aria-expanded="true"] .exam-list-less { display: inline; }
    .exam-list-toggle i { transition: transform 0.2s ease; }
    .exam-list-footer {
        display: flex;
        justify-content: center;
        margin: 0 -1rem -1rem;
        padding: 0.85rem 1rem;
        border-top: 1px solid #e2e8f0;
        background: #f8fafc;
    }
    .exam-list-toggle {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 0.5rem;
        min-width: 220px;
        padding: 0.55rem 1rem;
        border: 1px solid #c7d2fe;
        border-radius: 999px;
        background: #ffffff;
        color: #4338ca;
        font-size: 0.875rem;
        font-weight: 600;
        transition: background-color 0.2s ease, box-shadow 0.2s ease, border-color 0.2s ease;
    }
    .exam-list-toggle:hover { border-color: #a5b4fc; background: #eef2ff; box-shadow: 0 2px 6px rgba(79, 70, 229, 0.12); }
    .exam-list-toggle:focus-visible { outline: 2px solid #4f46e5; outline-offset: 3px; }
    .exam-list-toggle[aria-expanded="true"] i { transform: rotate(180deg); }
    .dashboard-extra-exam-rows.collapse.show { display: table-row-group; }

    /* Badge dan Ikon Header */
    .portal-badge {
        background: #f1f5f9;
        border: 1px solid #e2e8f0;
        color: #334155;
        font-size: 0.875rem;
    }
    .icon-box {
        width: 38px;
        height: 38px;
        display: flex;
        align-items: center;
        justify-content: center;
        border-radius: 8px;
        background: #f1f5f9;
        font-size: 1.2rem;
    }

    /* Tabel Kustom */
    .custom-table {
        --bs-table-bg: transparent;
        --bs-table-color: #1e293b;
        margin-bottom: 0;
    }
    .custom-table tbody tr:hover {
        background-color: #f8fafc !important;
    }

    /* Tombol Utama */
    .btn-portal-primary {
        background-color: #4f46e5;
        border-color: #4f46e5;
        color: white;
        font-weight: 500;
        transition: 0.3s;
    }
    .btn-portal-primary:hover {
        background-color: #4338ca;
        color: white;
    }

    /* Tombol Aksi Cepat (Navigasi Kanan) */
    .action-btn {
        display: flex;
        align-items: center;
        gap: 15px;
        padding: 12px 15px;
        background: #f8fafc;
        border: 1px solid #e2e8f0;
        border-radius: 10px;
        text-decoration: none;
        transition: all 0.2s ease;
    }
    .action-btn:hover {
        background: #eef2ff;
        border-color: #c7d2fe;
        transform: translateX(5px);
    }
    .icon-wrapper {
        width: 40px;
        height: 40px;
        display: flex;
        align-items: center;
        justify-content: center;
        border-radius: 8px;
        font-size: 1.2rem;
    }

    // Log Aktivitas 
    .log-item-hover {
        transition: background-color 0.15s ease;
    }
    .log-item-hover:hover {
        background-color: #f8fafc;
    }

</style>

@endsection