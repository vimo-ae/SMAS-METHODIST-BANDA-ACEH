<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\RosterService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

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
        $schedules = $connection->table('roster_entries')
            ->where('academic_year', RosterService::ACADEMIC_YEAR)
            ->orderByRaw("FIELD(day, 'senin', 'selasa', 'rabu', 'kamis', 'jumat', 'sabtu')")
            ->orderBy('start_time')
            ->orderBy('class_name')
            ->paginate(25);

        $classes = RosterService::CLASSES;
        $teachers = RosterService::TEACHERS;
        $subjects = RosterService::SUBJECT_STYLES;

        return view('admin.roster.index', compact('classes', 'teachers', 'subjects', 'schedules'));
    }

    public function store(Request $request)
    {
        $values = $request->validate([
            'class_name' => ['required', Rule::in(array_keys(RosterService::CLASSES))],
            'day' => 'required|in:'.implode(',', self::DAYS),
            'lesson' => 'required|integer|min:1|max:20',
            'start_time' => 'required|date_format:H:i',
            'end_time' => 'required|date_format:H:i|after:start_time',
            'subject_code' => ['required', Rule::in(array_keys(RosterService::SUBJECT_STYLES))],
            'teacher_code' => ['required', Rule::in(array_keys(RosterService::TEACHERS))],
        ], [
            'class_name.required' => 'Kelas wajib dipilih.',
            'day.required' => 'Hari wajib dipilih.',
            'lesson.required' => 'Jam pelajaran wajib dipilih.',
            'start_time.required' => 'Jam mulai wajib diisi.',
            'end_time.required' => 'Jam selesai wajib diisi.',
            'end_time.after' => 'Jam selesai harus setelah jam mulai.',
            'subject_code.required' => 'Mata pelajaran wajib dipilih.',
            'teacher_code.required' => 'Guru wajib dipilih.',
        ]);

        $connection = DB::connection('mysql_admin');
        $startTime = $values['start_time'].':00';
        $endTime = $values['end_time'].':00';

        $hasSameLesson = $connection->table('roster_entries')
            ->where('academic_year', RosterService::ACADEMIC_YEAR)
            ->where('day', $values['day'])
            ->where('class_name', $values['class_name'])
            ->where('lesson', (string) $values['lesson'])
            ->where('is_break', false)
            ->where('is_special', false)
            ->exists();

        $hasOverlap = $connection->table('roster_entries')
            ->where('academic_year', RosterService::ACADEMIC_YEAR)
            ->where('day', $values['day'])
            ->where('is_break', false)
            ->where('is_special', false)
            ->where('start_time', '<', $endTime)
            ->where('end_time', '>', $startTime)
            ->where(function ($query) use ($values) {
                $query->where('class_name', $values['class_name'])
                    ->orWhere('teacher_code', $values['teacher_code']);
            })
            ->exists();

        if ($hasSameLesson || $hasOverlap) {
            return back()
                ->withInput()
                ->withErrors([
                    'schedule' => 'Jadwal bentrok dengan jadwal lain untuk kelas atau guru tersebut.',
                ]);
        }

        $timeLabel = str_replace(':', '.', $values['start_time'])
            .' - '
            .str_replace(':', '.', $values['end_time']);

        $connection->table('roster_entries')->insert([
            'academic_year' => RosterService::ACADEMIC_YEAR,
            'day' => $values['day'],
            'lesson' => (string) $values['lesson'],
            'start_time' => $startTime,
            'end_time' => $endTime,
            'time_label' => $timeLabel,
            'is_break' => false,
            'is_special' => false,
            'activity' => null,
            'class_name' => $values['class_name'],
            'subject_code' => $values['subject_code'],
            'teacher_code' => $values['teacher_code'],
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return redirect()
            ->route('admin.roster')
            ->with('success', 'Jadwal roster berhasil dibuat dan akan tampil pada roster guru.');
    }

    public function destroy(Request $request)
    {
        $values = $request->validate([
            'id' => 'required|integer|min:1',
        ]);

        $deleted = DB::connection('mysql_admin')
            ->table('roster_entries')
            ->where('academic_year', RosterService::ACADEMIC_YEAR)
            ->where('id', $values['id'])
            ->delete();

        if ($deleted === 0) {
            return redirect()
                ->route('admin.roster')
                ->with('error', 'Jadwal tidak ditemukan atau sudah dihapus.');
        }

        return redirect()
            ->route('admin.roster')
            ->with('success', 'Jadwal roster berhasil dihapus.');
    }
}
