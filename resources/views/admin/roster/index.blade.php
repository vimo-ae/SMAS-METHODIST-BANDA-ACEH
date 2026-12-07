@extends('layouts.admin')

@section('title', 'Atur Roster Guru - Portal Akademik')

@section('content')
<div class="theme-portal rounded-4 shadow-sm">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-4 p-4 border-bottom">
        <div>
            <div class="text-uppercase tracking-wide text-accent fw-bold small mb-1">Akademik</div>
            <h2 class="fw-bold mb-1 text-dark">Atur Roster Guru</h2>
            <p class="text-muted-portal mb-0">
                Jadwal ini digunakan bersama oleh admin, guru, dan siswa untuk tahun ajaran {{ \App\Services\RosterService::ACADEMIC_YEAR }}.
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

            <form action="{{ route('admin.roster.store') }}" method="POST">
                @csrf
                <div class="row g-3 align-items-end">
                    <div class="col-12 col-md-6 col-xl-3">
                        <label for="class_name" class="form-label fw-semibold">Kelas</label>
                        <select id="class_name" name="class_name" class="form-select" required>
                            <option value="">-- Pilih Kelas --</option>
                            @foreach($classes as $className => $classInfo)
                                <option value="{{ $className }}" @selected(old('class_name') === $className)>
                                    {{ $className }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-6 col-md-3 col-xl-2">
                        <label for="day" class="form-label fw-semibold">Hari</label>
                        <select id="day" name="day" class="form-select" required>
                            @foreach(['senin' => 'Senin', 'selasa' => 'Selasa', 'rabu' => 'Rabu', 'kamis' => 'Kamis', 'jumat' => 'Jumat', 'sabtu' => 'Sabtu'] as $day => $label)
                                <option value="{{ $day }}" @selected(old('day', 'senin') === $day)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-6 col-md-3 col-xl-1">
                        <label for="lesson" class="form-label fw-semibold">Jam ke</label>
                        <input id="lesson" name="lesson" type="number" min="1" max="20"
                               class="form-control" value="{{ old('lesson', 1) }}" required>
                    </div>
                    <div class="col-6 col-md-3 col-xl-1">
                        <label for="start_time" class="form-label fw-semibold">Mulai</label>
                        <input id="start_time" name="start_time" type="time" class="form-control"
                               value="{{ old('start_time', '07:30') }}" required>
                    </div>
                    <div class="col-6 col-md-3 col-xl-1">
                        <label for="end_time" class="form-label fw-semibold">Selesai</label>
                        <input id="end_time" name="end_time" type="time" class="form-control"
                               value="{{ old('end_time', '08:10') }}" required>
                    </div>
                    <div class="col-12 col-md-6 col-xl-2">
                        <label for="subject_code" class="form-label fw-semibold">Mata Pelajaran</label>
                        <select id="subject_code" name="subject_code" class="form-select" required>
                            <option value="">-- Pilih Mapel --</option>
                            @foreach($subjects as $code => $subject)
                                <option value="{{ $code }}" @selected(old('subject_code') === $code)>
                                    {{ $subject['name'] }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-12 col-md-6 col-xl-2">
                        <label for="teacher_code" class="form-label fw-semibold">Guru</label>
                        <select id="teacher_code" name="teacher_code" class="form-select" required>
                            <option value="">-- Pilih Guru --</option>
                            @foreach($teachers as $code => $teacher)
                                <option value="{{ $code }}" @selected(old('teacher_code') === $code)>
                                    {{ $teacher['name'] }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-12 d-grid d-md-flex justify-content-md-end">
                        <button type="submit" class="btn btn-portal-primary">
                            <i class="bi bi-plus-lg me-1"></i> Buat Jadwal
                        </button>
                    </div>
                </div>
                <p class="text-muted-portal small mt-3 mb-0">
                    Jadwal bentrok untuk kelas atau guru yang sama akan ditolak. Perubahan juga tampil di roster guru.
                </p>
            </form>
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
                            <th>Jam ke</th>
                            <th>Kelas</th>
                            <th>Mata Pelajaran / Kegiatan</th>
                            <th>Guru</th>
                            <th class="text-end pe-4">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($schedules as $schedule)
                            @php
                                $isActivity = $schedule->is_break || $schedule->is_special;
                                $activityName = $schedule->activity ?: ($schedule->is_break ? 'Istirahat' : 'Kegiatan Khusus');
                                $scheduleName = $isActivity
                                    ? $activityName
                                    : ($subjects[$schedule->subject_code]['name'] ?? $schedule->subject_code);
                            @endphp
                            <tr>
                                <td class="ps-4">
                                    <div class="fw-bold text-dark">{{ ucfirst($schedule->day) }}</div>
                                    <small class="text-muted-portal">{{ $schedule->time_label }}</small>
                                </td>
                                <td>{{ $schedule->lesson }}</td>
                                <td class="fw-semibold text-dark">{{ $schedule->class_name ?? 'Semua kelas' }}</td>
                                <td>{{ $scheduleName }}</td>
                                <td>{{ $teachers[$schedule->teacher_code]['name'] ?? '-' }}</td>
                                <td class="text-end pe-4">
                                    <form action="{{ route('admin.roster.destroy') }}" method="POST"
                                          onsubmit="return confirm({{ \Illuminate\Support\Js::from('Hapus jadwal ' . $scheduleName . '?') }})">
                                        @csrf
                                        @method('DELETE')
                                        <input type="hidden" name="id" value="{{ $schedule->id }}">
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
