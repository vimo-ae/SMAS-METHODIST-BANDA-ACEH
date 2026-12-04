<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ClassSubjectTeacher;
use App\Models\SchoolClass;
use App\Models\Subject;
use App\Models\Teacher;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CstController extends Controller
{
    /**
     * Tabel yang merujuk cst_id. Kelas mapel TIDAK bisa dihapus
     * selama masih ada baris di salah satu tabel ini.
     * tabel => label untuk pesan error
     * (hapus baris yang tidak ingin ikut memblokir)
     */
    private const DEPENDENTS = [
        'cst_students'      => 'siswa terdaftar',
        'class_enrollments' => 'data pendaftaran kelas',
        'schedules'         => 'jadwal',
        'exams'             => 'ujian',
        'materials'         => 'materi',
        'assignments'       => 'tugas',
        'grades'            => 'nilai',
    ];

    public function index(Request $request)
    {
        $search = $request->input('search');

        $csts = ClassSubjectTeacher::with(['schoolClass', 'subject', 'teacher.user'])
            ->when($search, function ($query, $search) {
                return $query->where(function ($q) use ($search) {
                    $q->whereHas('subject', fn($sub) => $sub->where('name', 'like', "%{$search}%"))
                      ->orWhereHas('schoolClass', fn($cls) => $cls->where('name', 'like', "%{$search}%"))
                      ->orWhereHas('teacher.user', fn($usr) => $usr->where('name', 'like', "%{$search}%"))
                      ->orWhere('join_code', 'like', "%{$search}%");
                });
            })
            ->latest('cst_id')
            ->paginate(15)
            ->withQueryString();

        // cst_id (halaman ini) yang sudah dipakai => tombol hapus dikunci di view.
        // Satu query per tabel terkait, bukan per baris.
        $ids = $csts->pluck('cst_id')->all();
        $terkunci = collect();
        foreach (array_keys(self::DEPENDENTS) as $table) {
            $terkunci = $terkunci->merge(
                DB::table($table)->whereIn('cst_id', $ids)->distinct()->pluck('cst_id')
            );
        }
        $terkunci = $terkunci->unique()->flip();

        return view('admin.cst.index', compact('csts', 'search', 'terkunci'));
    }

    public function create()
    {
        $rooms = SchoolClass::orderBy('name')->get(); 
        $subjects = Subject::orderBy('name')->get();
        $teachers = Teacher::with('user')->get();

        return view('admin.cst.create', compact('rooms', 'subjects', 'teachers'));
    }

    public function store(Request $request)
    {
        // [CONSISTENCY] Validasi input sesuai PK/FK tabel classes, subjects, dan teachers
        $v = $request->validate([
            'class_id' => 'required|exists:classes,class_id',
            'subject_code' => 'required|exists:subjects,code',
            'teacher_id' => 'required|exists:teachers,nip',
            'academic_year' => 'required|string|max:9',
        ]);

        try {
            DB::beginTransaction();

            SchoolClass::where('class_id', $v['class_id'])->lockForUpdate()->first();

            $exists = ClassSubjectTeacher::where('class_id', $v['class_id'])
                ->where('subject_code', $v['subject_code'])
                ->where('academic_year', $v['academic_year'])
                ->lockForUpdate()
                ->exists();

            if ($exists) {
                DB::rollBack();
                return back()->withInput()->with('error', 'Kelas mata pelajaran ini sudah ada di ruang dan tahun ajaran tersebut.');
            }

            $cst = ClassSubjectTeacher::create($v);

            if (empty($cst->join_code)) {
                $generated = DB::select('CALL sp_generate_join_code(?)', [$cst->cst_id]);
                if (!empty($generated)) {
                    $cst->join_code = $generated[0]->join_code;
                }
            }

            DB::commit();

            return redirect()->route('admin.cst.index')
                ->with('success', 'Kelas mapel berhasil dibuat! Kode Gabung Kelas: ' . $cst->join_code);
        } catch (\Exception $e) {
            DB::rollBack();

            return back()->withInput()->with('error', 'Gagal membuat kelas mapel: ' . $e->getMessage());
        }
    }

    public function edit(ClassSubjectTeacher $cst)
    {
        $rooms = SchoolClass::orderBy('name')->get();
        $subjects = Subject::orderBy('name')->get();
        $teachers = Teacher::with('user')->get();

        return view('admin.cst.edit', compact('cst', 'rooms', 'subjects', 'teachers'));
    }

    public function update(Request $request, ClassSubjectTeacher $cst)
    {
        // [CONSISTENCY] Validasi struktur dan referential integrity
        $v = $request->validate([
            'class_id' => 'required|exists:classes,class_id',
            'subject_code' => 'required|exists:subjects,code',
            'teacher_id' => 'required|exists:teachers,nip',
            'academic_year' => 'required|string|max:9',
        ]);

        try {
            DB::beginTransaction();

            $lockedCst = ClassSubjectTeacher::where('cst_id', $cst->cst_id)->lockForUpdate()->first();

            $exists = ClassSubjectTeacher::where('class_id', $v['class_id'])
                ->where('subject_code', $v['subject_code'])
                ->where('academic_year', $v['academic_year'])
                ->where('cst_id', '!=', $cst->cst_id)
                ->lockForUpdate()
                ->exists();

            if ($exists) {
                DB::rollBack();
                return back()->withInput()->with('error', 'Perubahan dibatalkan karena akan menduplikat kelas yang sudah ada.');
            }

            $class = SchoolClass::where('class_id', $v['class_id'])->first();
            $subject = Subject::where('code', $v['subject_code'])->first();
            
            if ($class && $subject) {
                $cleanClass = preg_replace('/\s+/', '', $class->name);
                $v['join_code'] = strtoupper($subject->code . $cleanClass);
            }

            $lockedCst->update($v);

            DB::commit();

            return redirect()->route('admin.cst.index')
                ->with('success', 'Data kelas mapel berhasil diperbarui.');
        } catch (\Exception $e) {
            DB::rollBack();

            return back()->withInput()->with('error', 'Gagal memperbarui data kelas mapel: ' . $e->getMessage());
        }
    }

    public function destroy(ClassSubjectTeacher $cst)
    {
        try {
            DB::beginTransaction();

            $lockedCst = ClassSubjectTeacher::where('cst_id', $cst->cst_id)->lockForUpdate()->first();

            if (! $lockedCst) {
                DB::rollBack();
                return back()->with('error', 'Data kelas mapel tidak ditemukan.');
            }

            $terpakai = [];
            foreach (self::DEPENDENTS as $table => $label) {
                $jumlah = DB::table($table)->where('cst_id', $lockedCst->cst_id)->count();

                if ($jumlah > 0) {
                    $terpakai[] = "{$jumlah} {$label}";
                }
            }

            if (! empty($terpakai)) {
                DB::rollBack();

                return back()->with(
                    'error',
                    'Kelas mapel tidak bisa dihapus karena masih memiliki ' . implode(', ', $terpakai) . '.'
                );
            }

            $lockedCst->delete();

            DB::commit();

            return redirect()->route('admin.cst.index')->with('success', 'Kelas mapel berhasil dihapus.');
        } catch (\Exception $e) {
            DB::rollBack();

            return back()->with('error', 'Gagal menghapus kelas mapel: ' . $e->getMessage());
        }
    }
}