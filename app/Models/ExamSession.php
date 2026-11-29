<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class ExamSession extends Model
{
    protected $primaryKey = 'exam_session_id';

    protected $fillable = [
        'exam_id', 'student_id', 'token',
        'started_at', 'violation_start_id', 'finished_at', 'left_at', 'status',
        'retake_token_required',
    ];

    protected static function booted(): void
    {
        // token dibuat otomatis saat sesi dibuat
        static::creating(function (self $session) {
            $session->token ??= Str::random(40);
        });
    }

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'left_at' => 'datetime',
            'retake_token_required' => 'boolean',
        ];
    }

    // Dipakai kalau ada route seperti /sessions/{session}
    public function getRouteKeyName(): string
    {
        return 'exam_session_id';
    }

    public function exam()
    {
        return $this->belongsTo(Exam::class, 'exam_id', 'exam_id');
    }

    public function student()
    {
        return $this->belongsTo(Student::class, 'student_id', 'nis');
    }

    public function violations()
    {
        return $this->hasMany(ExamViolation::class, 'exam_session_id', 'exam_session_id');
    }

    /**
     * Batas waktu siswa: started_at + durasi ujian, tetapi tidak boleh melewati end_time ujian.
     * (Tidak disimpan di database, selalu dihitung.)
     */
    public function deadline(): \Illuminate\Support\Carbon
    {
        $deadline = $this->started_at->copy()->addMinutes($this->exam->duration_minutes);
    
        return $deadline->gt($this->exam->end_time) ? $this->exam->end_time->copy() : $deadline;
    }
    
    public function isRunning(): bool
    {
        return $this->status === 'berlangsung'
            && $this->started_at
            && $this->exam
            && now()->lt($this->deadline());
    }
}