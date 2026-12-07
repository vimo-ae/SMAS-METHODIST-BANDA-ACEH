@extends('layouts.admin')

@section('title', 'Atur Roster Guru - Portal Akademik')

@section('content')
<div class="theme-portal rounded-4 shadow-sm">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-4 p-4 border-bottom">
        <div>
            <div class="text-uppercase tracking-wide text-accent fw-bold small mb-1">Akademik</div>
            <h2 class="fw-bold mb-1 text-dark">Atur Roster Guru</h2>
            <p class="text-muted-portal mb-0">
                Buat dan kelola jadwal mengajar berdasarkan penugasan kelas mata pelajaran.
            </p>
        </div>
    </div>

    <div class="p-4 pt-0">
        @if(session('success'))
            <div class="alert alert-success alert-dismissible fade show rounded-3" role="alert">
                <i class="bi bi-check-circle-fill me-2"></i> {{ session('success') }}
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        @endif

        @if(session('error'))
            <div class="alert alert-danger alert-dismissible fade show rounded-3" role="alert">
                <i class="bi bi-exclamation-triangle-fill me-2"></i> {{ session('error') }}
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        @endif

        @if($errors->any())
            <div class="alert alert-danger rounded-3">
                <ul class="mb-0 small">
                    @foreach($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <section class="portal-card p-4 mb-4">
            <div class="d-flex align-items-center gap-2 mb-3">
                <i class="bi bi-calendar-plus text-accent fs-5"></i>
                <h5 class="fw-bold mb-0 text-dark">Buat Jadwal Roster</h5>
            </div>

            @if($assignments->isEmpty())
                <div class="alert alert-info mb-0">
                    Belum ada penugasan kelas mata pelajaran dengan guru aktif.
                    <a href="{{ route('admin.cst.create') }}" class="alert-link">Buat penugasan kelas mapel terlebih dahulu.</a>
                </div>
            @else
                <form action="{{ route('admin.roster.store') }}" method="POST">
                    @csrf
                    <div class="row g-3 align-items-end">
                        <div class="col-12 col-xl-5">
                            <label for="cst_id" class="form-label fw-semibold">Kelas, Mata Pelajaran, dan Guru</label>
                            <select id="cst_id" name="cst_id" class="form-select" required>
                                <option value="">-- Pilih Penugasan --</option>
                                @foreach($assignments as $assignment)
                                    <option value="{{ $assignment->cst_id }}" @selected(old('cst_id') === $assignment->cst_id)>
                                        {{ $assignment->class_name }} — {{ $assignment->subject_name }} — {{ $assignment->teacher_name ?? $assignment->teacher_id }}
                                        ({{ $assignment->academic_year }}, {{ ucfirst($assignment->semester) }})
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-12 col-sm-4 col-xl-2">
                            <label for="day" class="form-label fw-semibold">Hari</label>
                            <select id="day" name="day" class="form-select" required>
                                @foreach(['senin' => 'Senin', 'selasa' => 'Selasa', 'rabu' => 'Rabu', 'kamis' => 'Kamis', 'jumat' => 'Jumat', 'sabtu' => 'Sabtu'] as $day => $label)
                                    <option value="{{ $day }}" @selected(old('day', 'senin') === $day)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-6 col-sm-4 col-xl-2">
                            <label for="start_time" class="form-label fw-semibold">Jam Mulai</label>
                            <input id="start_time" name="start_time" type="time" class="form-control"
                                   value="{{ old('start_time', '07:30') }}" required>
                        </div>
                        <div class="col-6 col-sm-4 col-xl-2">
                            <label for="end_time" class="form-label fw-semibold">Jam Selesai</label>
                            <input id="end_time" name="end_time" type="time" class="form-control"
                                   value="{{ old('end_time', '08:10') }}" required>
                        </div>
                        <div class="col-12 col-xl-1 d-grid">
                            <button type="submit" class="btn btn-portal-primary">
                                <i class="bi bi-plus-lg me-1"></i> Buat
                            </button>
                        </div>
                    </div>
                    <p class="text-muted-portal small mt-3 mb-0">
                        Sistem menolak jadwal yang bentrok dengan kelas atau guru pada hari dan waktu yang sama.
                    </p>
                </form>
            @endif
        </section>

        <section class="portal-card overflow-hidden">
            <div class="card-header-portal d-flex justify-content-between align-items-center">
                <h5 class="fw-bold mb-0 text-dark">
                    <i class="bi bi-calendar-week text-accent me-2"></i>
                    Jadwal Terdaftar ({{ $schedules->total() }})
                </h5>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle custom-table mb-0">
                    <thead class="text-muted-portal small border-bottom border-secondary bg-light">
                        <tr>
                            <th class="ps-4">Hari / Waktu</th>
                            <th>Kelas</th>
                            <th>Mata Pelajaran</th>
                            <th>Guru</th>
                            <th>Tahun Ajaran / Semester</th>
                            <th class="text-end pe-4">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($schedules as $schedule)
                            <tr>
                                <td class="ps-4">
                                    <div class="fw-bold text-dark">{{ ucfirst($schedule->day) }}</div>
                                    <small class="text-muted-portal">
                                        {{ substr($schedule->start_time, 0, 5) }}–{{ substr($schedule->end_time, 0, 5) }}
                                    </small>
                                </td>
                                <td class="fw-semibold text-dark">{{ $schedule->class_name }}</td>
                                <td>{{ $schedule->subject_name }}</td>
                                <td>{{ $schedule->teacher_name ?? '-' }}</td>
                                <td>
                                    <span class="badge bg-info-subtle text-info-emphasis">
                                        {{ $schedule->academic_year }} · {{ ucfirst($schedule->semester) }}
                                    </span>
                                </td>
                                <td class="text-end pe-4">
                                    <form action="{{ route('admin.roster.destroy') }}" method="POST"
                                          onsubmit="return confirm({{ \Illuminate\Support\Js::from('Hapus jadwal ' . $schedule->subject_name . ' untuk kelas ' . $schedule->class_name . '?') }})">
                                        @csrf
                                        @method('DELETE')
                                        <input type="hidden" name="cst_id" value="{{ $schedule->cst_id }}">
                                        <input type="hidden" name="day" value="{{ $schedule->day }}">
                                        <input type="hidden" name="start_time" value="{{ $schedule->start_time }}">
                                        <input type="hidden" name="end_time" value="{{ $schedule->end_time }}">
                                        <button type="submit" class="btn btn-sm btn-outline-danger" aria-label="Hapus jadwal">
                                            <i class="bi bi-trash"></i>
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="text-center py-5 text-muted-portal">
                                    Belum ada jadwal roster. Gunakan formulir di atas untuk membuat jadwal pertama.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if($schedules->hasPages())
                <div class="p-3 border-top bg-light">
                    {{ $schedules->links() }}
                </div>
            @endif
        </section>
    </div>
</div>
<style>
    .theme-portal {
        background: #ffffff;
        color: #1e293b;
        min-height: 80vh;
        border: 1px solid #e2e8f0;
        font-family: 'Segoe UI', system-ui, -apple-system, sans-serif;
    }
    .text-accent { color: #4f46e5 !important; }
    .text-muted-portal { color: #64748b !important; }
    .border-secondary { border-color: #e2e8f0 !important; }
    .portal-card {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 12px;
        box-shadow: 0 1px 2px rgba(15, 23, 42, 0.04);
    }
    .card-header-portal {
        padding: 1rem 1.25rem;
        border-bottom: 1px solid #e2e8f0;
        background: #f8fafc;
        border-radius: 12px 12px 0 0;
    }
    .custom-table {
        --bs-table-bg: transparent;
        --bs-table-color: #1e293b;
    }
    .btn-portal-primary {
        background-color: #4f46e5;
        border-color: #4f46e5;
        color: #ffffff;
        font-weight: 500;
    }
    .btn-portal-primary:hover {
        background-color: #4338ca;
        border-color: #4338ca;
        color: #ffffff;
    }
</style>
@endsection
