<?php

declare(strict_types=1);

namespace Noerd\Agents\Data;

use Carbon\CarbonInterface;

/**
 * What a tenant spent of its AI budget at a moment of the calendar month, in USD.
 */
final readonly class AiBudgetMonth
{
    public function __construct(
        public float $spent,
        public ?float $limit,
        public CarbonInterface $now,
    ) {}

    public function day(): int
    {
        return $this->now->day;
    }

    public function days(): int
    {
        return $this->now->daysInMonth;
    }

    public function resetsAt(): CarbonInterface
    {
        return $this->now->copy()->startOfMonth()->addMonth();
    }

    /**
     * The share of the month that has passed, 0 to 1.
     */
    public function elapsed(): float
    {
        $start = $this->now->copy()->startOfMonth();

        return $start->diffInSeconds($this->now) / $start->diffInSeconds($this->resetsAt());
    }

    /**
     * What an even spending over the month would have used by now.
     */
    public function allowance(): ?float
    {
        return $this->limit === null ? null : $this->limit * $this->elapsed();
    }

    public function remaining(): ?float
    {
        return $this->limit === null ? null : max(0.0, $this->limit - $this->spent);
    }

    public function isUsedUp(): bool
    {
        return $this->limit !== null && $this->spent >= $this->limit;
    }

    public function isOverPace(): bool
    {
        return $this->limit !== null && $this->spent > $this->allowance();
    }

    /**
     * The used share in percent; 100 only once the budget is used up.
     */
    public function usedPercent(): ?int
    {
        if ($this->limit === null) {
            return null;
        }

        $percent = $this->limit > 0 ? (int) round($this->spent / $this->limit * 100) : 100;

        return $this->isUsedUp() ? max(100, $percent) : min(99, $percent);
    }
}
