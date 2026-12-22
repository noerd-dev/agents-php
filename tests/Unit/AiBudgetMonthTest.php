<?php

declare(strict_types=1);

use Illuminate\Support\Carbon;
use Noerd\Agents\Data\AiBudgetMonth;

it('measures the spending against the share of the month that has passed', function (float $spent, bool $overPace, bool $usedUp, int $percent, float $remaining): void {
    $month = new AiBudgetMonth($spent, 100.0, Carbon::parse('2026-06-16 00:00:00'));

    expect($month->elapsed())->toBe(0.5)
        ->and($month->allowance())->toBe(50.0)
        ->and($month->isOverPace())->toBe($overPace)
        ->and($month->isUsedUp())->toBe($usedUp)
        ->and($month->usedPercent())->toBe($percent)
        ->and($month->remaining())->toBe($remaining);
})->with([
    'below' => [40.0, false, false, 40, 60.0],
    'exactly on it' => [50.0, false, false, 50, 50.0],
    'above' => [60.0, true, false, 60, 40.0],
    'almost used up' => [99.75, true, false, 99, 0.25],
    'used up' => [100.0, true, true, 100, 0.0],
    'overshot' => [104.0, true, true, 104, 0.0],
]);

it('counts the days of the month and resets on the first of the next', function (string $now, int $day, int $days, string $resetsAt): void {
    $month = new AiBudgetMonth(0.0, 10.0, Carbon::parse($now));

    expect([$month->day(), $month->days(), $month->resetsAt()->toDateTimeString()])->toBe([$day, $days, $resetsAt]);
})->with([
    'the end of January' => ['2026-01-31 23:59:59', 31, 31, '2026-02-01 00:00:00'],
    'a leap February' => ['2028-02-01 00:00:00', 1, 29, '2028-03-01 00:00:00'],
    'December' => ['2026-12-22 16:00:00', 22, 31, '2027-01-01 00:00:00'],
]);

it('judges nothing without a limit', function (): void {
    $month = new AiBudgetMonth(1000.0, null, Carbon::parse('2026-06-16'));

    expect($month->isOverPace())->toBeFalse()
        ->and($month->isUsedUp())->toBeFalse()
        ->and($month->usedPercent())->toBeNull()
        ->and($month->allowance())->toBeNull()
        ->and($month->remaining())->toBeNull();
});

it('is used up from the start with a limit of zero', function (): void {
    expect(new AiBudgetMonth(0.0, 0.0, Carbon::parse('2026-06-01'))->usedPercent())->toBe(100);
});
