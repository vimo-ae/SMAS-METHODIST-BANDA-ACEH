<?php

namespace App\Console\Commands;

use App\Services\ExamWeightApplicator;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ApplyExamSubjectWeights extends Command
{
    protected $signature = 'exams:apply-subject-weights {--dry-run : Tampilkan perubahan tanpa menyimpan} {--force : Lewati konfirmasi}';
    protected $description = 'Terapkan bobot penilaian mapel eksak/non-eksak dan hitung ulang rekap semua ujian';

    public function handle(ExamWeightApplicator $applicator): int
    {
        $dryRun = $this->option('dry-run');
        if (!$dryRun && !$this->option('force') && !$this->confirm(
            'Bobot semua ujian akan diperbarui dan rekap nilai sesi selesai dihitung ulang. Lanjutkan?'
        )) {
            $this->warn('Tidak ada perubahan yang diterapkan.');

            return self::SUCCESS;
        }

        $summary = [
            'exams' => 0,
            'questions' => 0,
            'updated_questions' => 0,
            'sessions' => 0,
        ];

        DB::connection('mysql_guru')->table('exams')
            ->orderBy('exam_id')
            ->chunkById(100, function ($exams) use ($applicator, $dryRun, &$summary): void {
                foreach ($exams as $exam) {
                    $result = $applicator->apply((int) $exam->exam_id, $dryRun);
                    $summary['exams']++;
                    $summary['questions'] += $result['questions'];
                    $summary['updated_questions'] += $result['updated_questions'];
                    $summary['sessions'] += $result['recalculated_sessions'];
                }
            }, 'exam_id');

        $this->info(($dryRun ? 'Simulasi selesai' : 'Penerapan selesai') . ':');
        $this->table(
            ['Ujian', 'Soal diperiksa', 'Bobot diperbarui', $dryRun ? 'Sesi akan dihitung ulang' : 'Sesi dihitung ulang'],
            [[
                $summary['exams'],
                $summary['questions'],
                $summary['updated_questions'],
                $summary['sessions'],
            ]]
        );

        return self::SUCCESS;
    }
}
