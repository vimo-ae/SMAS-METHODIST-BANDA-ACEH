<?php

use App\Services\ExamWeightApplicator;
use Tests\TestCase;

uses(TestCase::class);

it('preserves the awarded essay percentage when its maximum weight changes', function () {
    expect(ExamWeightApplicator::rescaleEssayScore(5, 10, 8))->toBe(4.0)
        ->and(ExamWeightApplicator::rescaleEssayScore(9, 10, 8))->toBe(7.2)
        ->and(ExamWeightApplicator::rescaleEssayScore(12, 10, 8))->toBe(8.0);
});

it('clears impossible essay scores when the old or new maximum is zero', function () {
    expect(ExamWeightApplicator::rescaleEssayScore(1, 0, 8))->toBe(0.0)
        ->and(ExamWeightApplicator::rescaleEssayScore(1, 8, 0))->toBe(0.0);
});
