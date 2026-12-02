<?php

use App\Services\QuestionWeightConfiguration;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

uses(TestCase::class);

it('validates the 100-point total using the number of existing questions per type', function () {
    $weights = QuestionWeightConfiguration::forExistingQuestions(
        [
            'pilihan_ganda' => 2,
            'pilihan_ganda_kompleks' => 1,
            'benar_salah' => 1,
            'esai' => 1,
        ],
        [
            'pilihan_ganda' => 20,
            'pilihan_ganda_kompleks' => 15,
            'benar_salah' => 15,
            'esai' => 30,
            'menjodohkan' => 100,
        ],
        array_keys(config('school.question_types'))
    );

    expect($weights)->toBe([
        'pilihan_ganda' => 20,
        'pilihan_ganda_kompleks' => 15,
        'benar_salah' => 15,
        'esai' => 30,
    ]);
});

it('rejects a total that is not exactly 100 points', function () {
    expect(fn () => QuestionWeightConfiguration::forExistingQuestions(
        ['pilihan_ganda' => 1],
        ['pilihan_ganda' => 99.99],
        array_keys(config('school.question_types'))
    ))->toThrow(ValidationException::class);
});

it('requires a weight for every type that already has questions', function () {
    expect(fn () => QuestionWeightConfiguration::forExistingQuestions(
        ['pilihan_ganda' => 1, 'esai' => 1],
        ['pilihan_ganda' => 100],
        array_keys(config('school.question_types'))
    ))->toThrow(ValidationException::class);
});
