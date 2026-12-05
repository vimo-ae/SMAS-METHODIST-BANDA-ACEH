<?php

use App\Services\QuestionWeightConfiguration;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

uses(TestCase::class);

it('uses the exact-subject weights shown in the exam scheme', function () {
    $types = [
        ...array_fill(0, 10, 'pilihan_ganda'),
        ...array_fill(0, 10, 'pilihan_ganda_kompleks'),
        ...array_fill(0, 5, 'menjodohkan'),
        ...array_fill(0, 5, 'esai'),
    ];

    $weights = QuestionWeightConfiguration::forSubjectQuestions($types, 'Matematika');

    expect(array_sum($weights))->toBe(100.0)
        ->and(array_slice($weights, 0, 10))->toBe(array_fill(0, 10, 2.0))
        ->and(array_slice($weights, 10, 10))->toBe(array_fill(0, 10, 3.0))
        ->and(array_slice($weights, 20, 5))->toBe(array_fill(0, 5, 2.0))
        ->and(array_slice($weights, 25, 5))->toBe(array_fill(0, 5, 8.0));
});

it('uses the non-exact scheme and treats true-false as part of PGK', function () {
    $types = [
        ...array_fill(0, 10, 'pilihan_ganda'),
        ...array_fill(0, 10, 'pilihan_ganda_kompleks'),
        ...array_fill(0, 5, 'benar_salah'),
        ...array_fill(0, 5, 'menjodohkan'),
        ...array_fill(0, 5, 'esai'),
    ];

    $weights = QuestionWeightConfiguration::forSubjectQuestions($types, 'Bahasa Indonesia');

    expect(array_sum($weights))->toBe(100.0)
        ->and(array_slice($weights, 0, 10))->toBe(array_fill(0, 10, 2.0))
        ->and(array_slice($weights, 10, 15))->toBe(array_fill(0, 15, 2.0))
        ->and(array_slice($weights, 25, 5))->toBe(array_fill(0, 5, 2.0))
        ->and(array_slice($weights, 30, 5))->toBe(array_fill(0, 5, 8.0));
});

it('normalizes non-standard question counts to exactly 100 points', function () {
    $types = [
        ...array_fill(0, 20, 'pilihan_ganda'),
        ...array_fill(0, 5, 'pilihan_ganda_kompleks'),
        ...array_fill(0, 4, 'benar_salah'),
        ...array_fill(0, 4, 'menjodohkan'),
        ...array_fill(0, 2, 'esai'),
    ];

    $weights = QuestionWeightConfiguration::forSubjectQuestions($types, 'Fisika');

    expect(round(array_sum($weights), 2))->toBe(100.0)
        ->and(abs($weights[20] - $weights[25]))->toBeLessThanOrEqual(0.01)
        ->and(count($weights))->toBe(count($types));
});

it('classifies the requested exact subjects without case sensitivity', function () {
    expect(QuestionWeightConfiguration::isExactSubject('  eKoNoMi  '))->toBeTrue()
        ->and(QuestionWeightConfiguration::isExactSubject('Kimia'))->toBeTrue()
        ->and(QuestionWeightConfiguration::isExactSubject('Bahasa Inggris'))->toBeFalse();
});

it('rejects empty or unknown question types', function () {
    expect(fn () => QuestionWeightConfiguration::forSubjectQuestions([], 'Matematika'))
        ->toThrow(ValidationException::class)
        ->and(fn () => QuestionWeightConfiguration::forSubjectQuestions(['unknown'], 'Matematika'))
        ->toThrow(ValidationException::class);
});
