<?php

declare(strict_types=1);

namespace Noerd\Agents\CustomPages;

use Illuminate\Database\Eloquent\Model;
use Noerd\Agents\Data\AiBudgetMonth;
use Noerd\Agents\Services\AiBudgetService;
use Noerd\CustomPages\Attributes\Tool;
use Noerd\CustomPages\CustomPage;
use Noerd\Helpers\CurrencyHelper;
use Noerd\Helpers\FormatHelper;
use Noerd\Helpers\TenantHelper;
use Noerd\Presenters\LinkResolver;

final class AiBudget extends CustomPage
{
    public function props(?Model $record, array $query = []): array
    {
        $month = AiBudgetService::currentMonth(TenantHelper::requireTenantId());

        return [
            'title' => __('AI Budget'),
            'status' => self::status($month),
            'message' => self::message($month),
            'month' => FormatHelper::monthName($month->now, withYear: true),
            'resetsOn' => FormatHelper::longDate($month->resetsAt()),
            'day' => $month->day(),
            'days' => $month->days(),
            'elapsedPercent' => round($month->elapsed() * 100, 2),
            'usedPercent' => $month->usedPercent(),
            'usedText' => $month->usedPercent() === null ? null : FormatHelper::percent($month->usedPercent()),
            'spent' => self::usd($month->spent),
            'limit' => self::usd($month->limit),
            'remaining' => self::usd($month->remaining()),
            'allowance' => self::usd($month->allowance()),
            'runsLink' => [
                'url' => LinkResolver::url('noerd-agents.ai-runs.index', ['filter' => ['started_from' => $month->now->copy()->startOfMonth()->toDateString()]]),
                'modal' => false,
                'newTab' => false,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    #[Tool('What the company spent of its AI budget this calendar month in USD, the share of the month that has passed and whether the spending is ahead of it. A limit of null means there is none.', readOnly: true)]
    public function currentMonth(): array
    {
        $month = AiBudgetService::currentMonth(TenantHelper::requireTenantId());

        return [
            'status' => self::status($month),
            'spent_usd' => round($month->spent, 4),
            'limit_usd' => $month->limit,
            'remaining_usd' => $month->remaining() === null ? null : round($month->remaining(), 4),
            'allowance_until_now_usd' => $month->allowance() === null ? null : round($month->allowance(), 4),
            'used_percent' => $month->usedPercent(),
            'day' => $month->day(),
            'days' => $month->days(),
            'resets_on' => $month->resetsAt()->toDateString(),
        ];
    }

    /**
     * @return 'unlimited'|'used_up'|'over_pace'|'within_pace'
     */
    private static function status(AiBudgetMonth $month): string
    {
        return match (true) {
            $month->limit === null => 'unlimited',
            $month->isUsedUp() => 'used_up',
            $month->isOverPace() => 'over_pace',
            default => 'within_pace',
        };
    }

    private static function message(AiBudgetMonth $month): string
    {
        $difference = self::usd(abs($month->spent - (float) $month->allowance()));

        return match (self::status($month)) {
            'unlimited' => __('No monthly limit is set.'),
            'used_up' => __('The AI budget of this month is used up. It renews on the first of next month.'),
            'over_pace' => __('You have used :amount more than planned up to today.', ['amount' => $difference]),
            'within_pace' => __('You are within the budget, :amount below the plan up to today.', ['amount' => $difference]),
        };
    }

    private static function usd(?float $amount): ?string
    {
        return $amount === null ? null : CurrencyHelper::formatIn($amount, 'USD');
    }
}
