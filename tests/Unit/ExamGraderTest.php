<?php

use App\Models\ExamQuestion;
use App\Services\ExamGrader;
use Tests\TestCase;

uses(TestCase::class);

it('normalizes the final score when the total question weight is not 100', function () {
    expect(ExamGrader::normalizeScore(9.75, 40))->toBe(24.38)
        ->and(ExamGrader::normalizeScore(9.75, 0))->toBe(0.0);
});

it('keeps the raw earned score when question weights total 100', function () {
    expect(ExamGrader::normalizeScore(85, 100))->toBe(85.0)
        ->and(ExamGrader::normalizeScore(105, 100))->toBe(100.0);
});

it('awards partial credit per correct true-false statement', function () {
    $question = new ExamQuestion([
        'question_type' => 'benar_salah',
        'options' => ['Pernyataan A', 'Pernyataan B'],
        'correct_answer' => [true, false],
        'score_weight' => 3,
    ]);
    $grader = app(ExamGrader::class);

    expect($grader->gradeQuestion($question, [true, false]))->toBe([3.0, true])
        ->and($grader->gradeQuestion($question, [true, true]))->toBe([1.5, false])
        ->and($grader->gradeQuestion($question, [true]))->toBe([1.5, false])
        ->and($grader->gradeQuestion($question, []))->toBe([0.0, false]);
});

it('rounds partial true-false credit to two decimals and never exceeds the question weight', function () {
    $question = new ExamQuestion([
        'question_type' => 'benar_salah',
        'options' => ['A', 'B', 'C'],
        'correct_answer' => [true, false, true],
        'score_weight' => 2,
    ]);

    expect(app(ExamGrader::class)->gradeQuestion($question, [true, true, false]))
        ->toBe([0.67, false]);
});

it('keeps every correct true-false statement when one statement is wrong', function () {
    $question = new ExamQuestion([
        'question_type' => 'benar_salah',
        'options' => ['A', 'B', 'C'],
        'correct_answer' => [true, false, true],
        'score_weight' => 3,
    ]);

    expect(app(ExamGrader::class)->gradeQuestion($question, [true, true, true]))
        ->toBe([2.0, false]);
});

it('interprets string true-false keys and answers instead of treating the string false as true', function () {
    $question = new ExamQuestion([
        'question_type' => 'benar_salah',
        'options' => ['A', 'B', 'C'],
        'correct_answer' => ['true', 'false', 'true'],
        'score_weight' => 2.94,
    ]);

    expect(app(ExamGrader::class)->gradeQuestion($question, ['true', 'false', 'benar']))
        ->toBe([2.94, true])
        ->and(app(ExamGrader::class)->gradeQuestion($question, ['true', 'true', 'benar']))
        ->toBe([1.96, false]);
});

it('grades JSON-encoded answers for structured question types', function () {
    $grader = app(ExamGrader::class);
    $trueFalse = new ExamQuestion([
        'question_type' => 'benar_salah',
        'options' => ['Pernyataan A', 'Pernyataan B'],
        'correct_answer' => [true, false],
        'score_weight' => 2.94,
    ]);
    $complexChoice = new ExamQuestion([
        'question_type' => 'pilihan_ganda_kompleks',
        'options' => ['A', 'B', 'C'],
        'correct_answer' => [0, 2],
        'score_weight' => 3,
    ]);
    $matching = new ExamQuestion([
        'question_type' => 'menjodohkan',
        'options' => ['left' => ['A', 'B'], 'right' => ['X', 'Y']],
        'correct_answer' => ['0' => 1, '1' => 0],
        'score_weight' => 2,
    ]);

    expect($grader->gradeQuestion($trueFalse, '[true,false]'))->toBe([2.94, true])
        ->and($grader->gradeQuestion($complexChoice, '[0,2]'))->toBe([3.0, true])
        ->and($grader->gradeQuestion($matching, '{"0":1,"1":0}'))->toBe([2.0, true]);
});

it('keeps correct complex-choice credit when the answer count does not exceed the key count', function () {
    $question = new ExamQuestion([
        'question_type' => 'pilihan_ganda_kompleks',
        'options' => ['A', 'B', 'C', 'D', 'E'],
        'correct_answer' => [0, 2, 4],
        'score_weight' => 10,
    ]);
    $grader = app(ExamGrader::class);

    expect($grader->gradeQuestion($question, [0, 1, 3]))->toBe([3.33, false])
        ->and($grader->gradeQuestion($question, [0, 2, 1]))->toBe([6.67, false])
        ->and($grader->gradeQuestion($question, [0, 1, 2, 3]))->toBe([3.33, false])
        ->and($grader->gradeQuestion($question, [0, 1, 2, 3, 4]))->toBe([0.0, false]);
});

it('subtracts one correct-answer credit when a complex choice has one extra selection', function () {
    $question = new ExamQuestion([
        'question_type' => 'pilihan_ganda_kompleks',
        'options' => ['A', 'B', 'C', 'D', 'E'],
        'correct_answer' => [0, 2, 3],
        'score_weight' => 9,
    ]);

    expect(app(ExamGrader::class)->gradeQuestion($question, [0, 1, 2, 3]))
        ->toBe([6.0, false]);
});

it('awards matching credit only for correct pairs and ignores unanswered pairs', function () {
    $question = new ExamQuestion([
        'question_type' => 'menjodohkan',
        'options' => ['left' => ['A', 'B', 'C'], 'right' => ['X', 'Y', 'Z']],
        'correct_answer' => ['0' => 1, '1' => 0, '2' => 2],
        'score_weight' => 3,
    ]);
    $grader = app(ExamGrader::class);

    expect($grader->gradeQuestion($question, ['0' => 1, '1' => 0, '2' => 2]))
        ->toBe([3.0, true])
        ->and($grader->gradeQuestion($question, ['0' => 1, '1' => 1, '2' => 2]))
        ->toBe([2.0, false])
        ->and($grader->gradeQuestion($question, ['0' => 0, '1' => 1, '2' => 1]))
        ->toBe([0.0, false])
        ->and($grader->gradeQuestion($question, ['0' => 1]))
        ->toBe([1.0, false])
        ->and($grader->gradeQuestion($question, '{"0":1,"1":"","2":null}'))
        ->toBe([1.0, false]);
});

it('leaves essay scoring for the teacher', function () {
    $question = new ExamQuestion([
        'question_type' => 'esai',
        'score_weight' => 4,
    ]);

    expect(app(ExamGrader::class)->gradeQuestion($question, 'Jawaban siswa'))
        ->toBe([0.0, null]);
});

it('grades the selected multiple-choice option by its key or letter', function () {
    $question = new ExamQuestion([
        'question_type' => 'pilihan_ganda',
        'options' => ['Opsi A', 'Opsi B'],
        'correct_answer' => 0,
        'score_weight' => 50,
    ]);
    $grader = app(ExamGrader::class);

    expect($grader->gradeQuestion($question, '0'))->toBe([50.0, true])
        ->and($grader->gradeQuestion($question, 'A'))->toBe([50.0, true])
        ->and($grader->gradeQuestion($question, '1'))->toBe([0.0, false]);
});

it('resolves stored multiple-choice keys into option indexes', function () {
    $options = ['Pilihan A', 'Pilihan B', 'Pilihan C'];

    expect(ExamGrader::optionIndex('2', $options))->toBe(2)
        ->and(ExamGrader::optionIndex(1, $options))->toBe(1)
        ->and(ExamGrader::optionIndex('C', $options))->toBe(2)
        ->and(ExamGrader::optionIndex('[2]', $options))->toBe(2)
        ->and(ExamGrader::optionIndex('9', $options))->toBeNull();
});
