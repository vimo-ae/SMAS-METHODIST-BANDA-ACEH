<?php

namespace App\Services;

use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class QuestionWeightConfiguration
{
    private const EXACT_SUBJECTS = [
        'fisika',
        'biologi',
        'kimia',
        'ekonomi',
        'matematika',
    ];

    public static function isExactSubject(string $subjectName): bool
    {
        return in_array(Str::lower(trim($subjectName)), self::EXACT_SUBJECTS, true);
    }

    public static function baseWeightsForSubject(string $subjectName): array
    {
        $complexWeight = self::isExactSubject($subjectName) ? 3 : 2;

        return [
            'pilihan_ganda' => 2,
            'pilihan_ganda_kompleks' => $complexWeight,
            'benar_salah' => $complexWeight,
            'menjodohkan' => 2,
            'esai' => 8,
        ];
    }

    /**
     * Return per-question weights in the same order as the supplied question types.
     * Largest-remainder allocation keeps the stored two-decimal weights at exactly 100 points.
     */
    public static function forSubjectQuestions(array $questionTypes, string $subjectName): array
    {
        if ($questionTypes === []) {
            throw ValidationException::withMessages([
                'weights' => 'Belum ada soal yang dapat diatur bobotnya.',
            ]);
        }

        $baseWeights = self::baseWeightsForSubject($subjectName);
        $points = [];
        foreach ($questionTypes as $type) {
            if (! array_key_exists($type, $baseWeights)) {
                throw ValidationException::withMessages([
                    'weights' => 'Ditemukan tipe soal yang tidak dikenali. Periksa kembali bank soal sebelum mengatur bobot.',
                ]);
            }

            $points[] = $baseWeights[$type];
        }

        $totalBasePoints = array_sum($points);
        if ($totalBasePoints <= 0) {
            throw ValidationException::withMessages([
                'weights' => 'Total bobot soal tidak dapat dihitung.',
            ]);
        }

        $weightsInCents = [];
        $remainders = [];
        foreach ($points as $index => $baseWeight) {
            $numerator = $baseWeight * 10000;
            $weightsInCents[$index] = intdiv($numerator, $totalBasePoints);
            $remainders[$index] = $numerator % $totalBasePoints;
        }

        $remainingCents = 10000 - array_sum($weightsInCents);
        $remainderOrder = array_keys($remainders);
        usort($remainderOrder, function (int $left, int $right) use ($remainders): int {
            return $remainders[$right] <=> $remainders[$left]
                ?: $left <=> $right;
        });

        for ($index = 0; $index < $remainingCents; $index++) {
            $weightsInCents[$remainderOrder[$index]]++;
        }

        return array_map(
            static fn (int $weightInCents): float => $weightInCents / 100,
            $weightsInCents
        );
    }
}
