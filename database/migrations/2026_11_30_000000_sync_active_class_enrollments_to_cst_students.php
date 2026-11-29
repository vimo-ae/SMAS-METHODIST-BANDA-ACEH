<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $connection = DB::connection('mysql_admin');

        $connection->table('class_enrollments')
            ->where('status', 'aktif')
            ->orderBy('enrollment_id')
            ->chunkById(500, function ($enrollments) use ($connection) {
                $now = now();
                $rows = $enrollments->map(fn ($enrollment) => [
                    'cst_id' => $enrollment->cst_id,
                    'students_id' => $enrollment->students_id,
                    'status' => 'aktif',
                    'joined_at' => $enrollment->enrolled_at ?? $now,
                    'left_at' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ])->all();

                $connection->table('cst_students')->upsert(
                    $rows,
                    ['cst_id', 'students_id'],
                    ['status', 'left_at', 'updated_at']
                );
            }, 'enrollment_id');
    }

    public function down(): void {}
};
