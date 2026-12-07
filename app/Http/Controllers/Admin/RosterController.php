<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class RosterController extends Controller
{
    private const DAYS = [
        'senin',
        'selasa',
        'rabu',
        'kamis',
        'jumat',
        'sabtu',
    ];

    public function index()
    {
        $connection = DB::connection('mysql_admin');

        $assignments = $connection->table('class_subject_teacher as cst')
            ->join('classes as school_class', 'school_class.class_id', '=', 'cst.class_id')
            ->join('subjects', 'subjects.code', '=', 'cst.subject_code')
            ->join('teachers', 'teachers.nip', '=', 'cst.teacher_id')
            ->leftJoin('users', 'users.user_id', '=', 'teachers.nip')
            ->where('teachers.status', 'aktif')
            ->select([
                'cst.cst_id',
                'cst.academic_year',
                'cst.semester',
                'school_class.name as class_name',
                'subjects.name as subject_name',
                'teachers.nip as teacher_id',
                'users.name as teacher_name',
            ])
            ->orderBy('school_class.name')
            ->orderBy('subjects.name')
            ->get();

        $schedules = $connection->table('schedules as schedule')
            ->join('class_subject_teacher as cst', 'cst.cst_id', '=', 'schedule.cst_id')
            ->join('classes as school_class', 'school_class.class_id', '=', 'cst.class_id')
            ->join('subjects', 'subjects.code', '=', 'cst.subject_code')
            ->join('teachers', 'teachers.nip', '=', 'cst.teacher_id')
            ->leftJoin('users', 'users.user_id', '=', 'teachers.nip')
            ->select([
                'schedule.cst_id',
                'schedule.day',
                'schedule.start_time',
                'schedule.end_time',
                'cst.academic_year',
                'cst.semester',
                'school_class.name as class_name',
                'subjects.name as subject_name',
                'users.name as teacher_name',
            ])
            ->orderByRaw("FIELD(schedule.day, 'senin', 'selasa', 'rabu', 'kamis', 'jumat', 'sabtu')")
            ->orderBy('schedule.start_time')
            ->orderBy('school_class.name')
            ->paginate(25);

        return view('admin.roster.index', compact('assignments', 'schedules'));
    }

    public function store(Request $request)
    {
        $values = $request->validate([
            'cst_id' => 'required|string|max:20',
            'day' => 'required|in:' . implode(',', self::DAYS),
            'start_time' => 'required|date_format:H:i',
            'end_time' => 'required|date_format:H:i|after:start_time',
        ], [
            'cst_id.required' => 'Kelas, mata pelajaran, dan guru wajib dipilih.',
            'day.required' => 'Hari wajib dipilih.',
            'start_time.required' => 'Jam mulai wajib diisi.',
            'end_time.required' => 'Jam selesai wajib diisi.',
            'end_time.after' => 'Jam selesai harus setelah jam mulai.',
        ]);

        $connection = DB::connection('mysql_admin');
        $startTime = $values['start_time'] . ':00';
        $endTime = $values['end_time'] . ':00';

        $result = $connection->transaction(function () use (
            $connection,
            $values,
            $startTime,
            $endTime
        ) {
            $assignment = $connection->table('class_subject_teacher as cst')
                ->join('teachers', 'teachers.nip', '=', 'cst.teacher_id')
                ->where('cst.cst_id', $values['cst_id'])
                ->where('teachers.status', 'aktif')
                ->select(['cst.class_id', 'cst.teacher_id'])
                ->lockForUpdate()
                ->first();

            if (! $assignment) {
                return 'assignment-unavailable';
            }

            $hasConflict = $connection->table('schedules as existing_schedule')
                ->join('class_subject_teacher as existing_cst', 'existing_cst.cst_id', '=', 'existing_schedule.cst_id')
                ->where('existing_schedule.day', $values['day'])
                ->where('existing_schedule.start_time', '<', $endTime)
                ->where('existing_schedule.end_time', '>', $startTime)
                ->where(function ($query) use ($assignment) {
                    $query->where('existing_cst.class_id', $assignment->class_id)
                        ->orWhere('existing_cst.teacher_id', $assignment->teacher_id);
                })
                ->exists();

            if ($hasConflict) {
                return 'conflict';
            }

            $connection->table('schedules')->insert([
                'cst_id' => $values['cst_id'],
                'day' => $values['day'],
                'start_time' => $startTime,
                'end_time' => $endTime,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return 'created';
        });

        if ($result === 'assignment-unavailable') {
            return back()
                ->withInput()
                ->withErrors([
                    'cst_id' => 'Penugasan kelas mapel tidak ditemukan atau guru tidak berstatus aktif.',
                ]);
        }

        if ($result === 'conflict') {
            return back()
                ->withInput()
                ->withErrors([
                    'schedule' => 'Jadwal bentrok dengan jadwal lain untuk kelas atau guru tersebut.',
                ]);
        }

        return redirect()
            ->route('admin.roster')
            ->with('success', 'Jadwal roster berhasil dibuat.');
    }

    public function destroy(Request $request)
    {
        $values = $request->validate([
            'cst_id' => 'required|string|max:20',
            'day' => 'required|in:' . implode(',', self::DAYS),
            'start_time' => 'required|date_format:H:i:s',
            'end_time' => 'required|date_format:H:i:s',
        ]);

        $deleted = DB::connection('mysql_admin')
            ->table('schedules')
            ->where('cst_id', $values['cst_id'])
            ->where('day', $values['day'])
            ->where('start_time', $values['start_time'])
            ->where('end_time', $values['end_time'])
            ->delete();

        if ($deleted === 0) {
            return redirect()
                ->route('admin.roster')
                ->with('error', 'Jadwal tidak ditemukan atau sudah dihapus.');
        }

        return redirect()
            ->route('admin.roster')
            ->with('success', "{$deleted} jadwal berhasil dihapus.");
    }
}
