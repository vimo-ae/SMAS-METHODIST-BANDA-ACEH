<?php

namespace App\Services;

use Illuminate\Validation\ValidationException;

class QuestionWeightConfiguration
{
    public static function forExistingQuestions(array $counts, array $weights, array $types): array
    {
        if ($counts === []) {
            throw ValidationException::withMessages([
                'weights' => 'Belum ada soal yang dapat diatur bobotnya.',
            ]);
        }

        if (array_diff(array_keys($counts), $types) !== []) {
            throw ValidationException::withMessages([
                'weights' => 'Ditemukan tipe soal yang tidak dikenali. Periksa kembali bank soal sebelum mengatur bobot.',
            ]);
        }

        $totalWeight = 0.0;
        foreach ($counts as $type => $count) {
            if (! array_key_exists($type, $weights)) {
                throw ValidationException::withMessages([
                    'weights' => 'Isi bobot per soal untuk setiap tipe yang memiliki soal.',
                ]);
            }

            $totalWeight += $count * $weights[$type];
        }

        if (abs($totalWeight - 100) >= 0.005) {
            throw ValidationException::withMessages([
                'weights' => 'Total bobot semua soal harus tepat 100 poin.',
            ]);
        }

        return array_intersect_key($weights, $counts);
    }
}
