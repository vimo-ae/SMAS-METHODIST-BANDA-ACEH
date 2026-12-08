<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SchoolClass;
use App\Models\Teacher;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SchoolClassController extends Controller
{
    public function index(Request $request)
    {
        $query = SchoolClass::with('homeroomTeacher.user')
            ->withCount(['students', 'classSubjectTeachers']);

        if ($request->filled('search')) {
            $term = $request->search;
            $query->where(function ($q) use ($term) {
                $q->where('name', 'like', "%{$term}%")
                  ->orWhere('academic_year', 'like', "%{$term}%")
                  ->orWhere('homeroom_teacher_id', 'like', "%{$term}%")
                  ->orWhereHas('homeroomTeacher.user', function ($u) use ($term) {
                      $u->where('name', 'like', "%{$term}%");
                  });
            });
        }

        if ($request->filled('academic_year')) {
            $query->where('academic_year', $request->academic_year);
        }

        $classes = $query->orderBy('name')->paginate(15)->withQueryString();

        $academicYears = SchoolClass::whereNotNull('academic_year')
            ->distinct()
            ->orderByDesc('academic_year')
            ->pluck('academic_year');

        $classIds = $classes->pluck('class_id')->all();

        $studentsByClass = DB::connection('mysql_admin')
            ->table('students as s')
            ->leftJoin('users as u', 'u.user_id', '=', 's.nis')
            ->whereIn('s.class_id', $classIds)
            ->select(
                's.class_id',
                's.nis',
                's.nisn',
                'u.name as student_name',
                's.gender',
                's.status'
            )
            ->orderBy('u.name')
            ->get()
            ->groupBy(fn ($item) => (string) $item->class_id);

        $allClasses = SchoolClass::on('mysql_admin')->orderBy('name')->get();
        $teachers = Teacher::on('mysql_admin')
            ->with('user')
            ->orderBy('nip')
            ->get();

        return view('admin.classes.index', [
            'classes'         => $classes,
            'academicYears'   => $academicYears,
            'studentsByClass' => $studentsByClass,
            'allClasses'      => $allClasses,
            'teachers'        => $teachers,
        ]);
    }

    public function updateHomeroomTeacher(Request $request, string $classId)
    {
        $validated = $request->validate([
            'homeroom_teacher_id' => 'nullable|string|exists:mysql_admin.teachers,nip',
        ], [
            'homeroom_teacher_id.exists' => 'Guru yang dipilih tidak ditemukan.',
        ]);

        $connection = DB::connection('mysql_admin');
        $className = $connection->transaction(function () use ($connection, $classId, $validated) {
            $class = $connection->table('classes')
                ->where('class_id', $classId)
                ->lockForUpdate()
                ->first();

            if (! $class) {
                return null;
            }

            $connection->table('classes')
                ->where('class_id', $classId)
                ->update([
                    'homeroom_teacher_id' => $validated['homeroom_teacher_id'] ?? null,
                ]);

            return $class->name;
        });

        if ($className === null) {
            return redirect()
                ->route('admin.classes.index')
                ->with('error', 'Data kelas tidak ditemukan.');
        }

        return redirect()
            ->route('admin.classes.index')
            ->with('success', "Wali kelas untuk kelas {$className} berhasil diperbarui.");
    }

    /**
     * Memindahkan seluruh siswa aktif dari satu kelas ke kelas lain menggunakan Stored Procedure sp_promote_class.
     */
    public function promote(Request $request)
    {
        $request->validate([
            'from_class_id' => 'required|exists:mysql_admin.classes,class_id',
            'to_class_id'   => 'required|different:from_class_id|exists:mysql_admin.classes,class_id',
        ], [
            'from_class_id.required' => 'Kelas asal wajib dipilih.',
            'to_class_id.required'   => 'Kelas tujuan wajib dipilih.',
            'to_class_id.different'  => 'Kelas tujuan tidak boleh sama dengan kelas asal.',
        ]);

        try {
            $result = DB::connection('mysql_admin')->select(
                'CALL sp_promote_class(?, ?)',
                [$request->from_class_id, $request->to_class_id]
            );

            $count = $result[0]->promoted_students ?? 0;

            return redirect()
                ->route('admin.classes.index')
                ->with('success', "Proses kenaikan kelas berhasil diproses melalui Stored Procedure sp_promote_class. {$count} siswa aktif berhasil dipindahkan.");
        } catch (\Throwable $e) {
            return redirect()
                ->route('admin.classes.index')
                ->with('error', 'Gagal memproses kenaikan kelas: ' . $e->getMessage());
        }
    }

    public function create()
    {
        $teachers = Teacher::with('user')->get();

        return view('admin.classes.create', compact('teachers'));
    }

    public function store(Request $request)
    {
        $v = $request->validate([
            'name' => 'required|string|max:50',

            'homeroom_teacher_id' => [
                'nullable',
                'exists:teachers,nip'
            ],

            'academic_year' => [
                'required',
                'string',
                'max:9'
            ],
        ]);

        // class_id tidak auto-increment, jadi dibuat berurutan
        $v['class_id'] = (SchoolClass::max('class_id') ?? 100) + 1;
        (new SchoolClass)->forceFill($v)->save();

        return redirect()
            ->route('admin.classes.index')
            ->with('success', 'Kelas berhasil ditambahkan.');
    }

    public function edit(SchoolClass $class)
    {
        $teachers = Teacher::with('user')->get();

        return view('admin.classes.edit', [
            'schoolClass' => $class,
            'teachers' => $teachers
        ]);
    }

    public function update(Request $request, SchoolClass $class)
    {
        $v = $request->validate([
            'name' => 'required|string|max:50',

            'homeroom_teacher_id' => [
                'nullable',
                'exists:teachers,nip'
            ],

            'academic_year' => [
                'required',
                'string',
                'max:9'
            ],
        ]);

        $class->update($v);

        return redirect()
            ->route('admin.classes.index')
            ->with('success', 'Kelas berhasil diperbarui.');
    }

    public function destroy(string $classId)
    {
        $connection = DB::connection('mysql_admin');

        $result = $connection->transaction(function () use ($connection, $classId) {
            $class = $connection->table('classes')
                ->where('class_id', $classId)
                ->lockForUpdate()
                ->first();

            if (! $class) {
                return ['status' => 'missing'];
            }

            $studentCount = $connection->table('students')
                ->where('class_id', $classId)
                ->count();
            $classSubjectCount = $connection->table('class_subject_teacher')
                ->where('class_id', $classId)
                ->count();

            if ($studentCount > 0 || $classSubjectCount > 0) {
                return [
                    'status' => 'in_use',
                    'class_name' => $class->name,
                    'student_count' => $studentCount,
                    'class_subject_count' => $classSubjectCount,
                ];
            }

            $connection->table('classes')
                ->where('class_id', $classId)
                ->delete();

            return [
                'status' => 'deleted',
                'class_name' => $class->name,
            ];
        });

        if ($result['status'] === 'missing') {
            return redirect()
                ->route('admin.classes.index')
                ->with('error', 'Data kelas tidak ditemukan atau sudah dihapus.');
        }

        if ($result['status'] === 'in_use') {
            $relations = [];

            if ($result['student_count'] > 0) {
                $relations[] = $result['student_count'] . ' siswa';
            }

            if ($result['class_subject_count'] > 0) {
                $relations[] = $result['class_subject_count'] . ' kelas mata pelajaran';
            }

            return redirect()
                ->route('admin.classes.index')
                ->with(
                    'error',
                    "Kelas {$result['class_name']} tidak bisa dihapus karena masih terhubung dengan "
                    . implode(' dan ', $relations)
                    . '. Pindahkan atau hapus data terkait terlebih dahulu.'
                );
        }

        return redirect()
            ->route('admin.classes.index')
            ->with('success', "Kelas {$result['class_name']} berhasil dihapus.");
    }
}