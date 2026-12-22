<?php

declare(strict_types=1);

namespace Noerd\Agents\Services;

use Illuminate\Support\Facades\DB;
use Noerd\Agents\Data\AiBudgetMonth;
use Noerd\Agents\Exceptions\AiBudgetExceededException;
use Noerd\Agents\Models\AiUsageLimit;

/**
 * The monthly AI budget of a tenant in USD; a run already going may overshoot it once.
 */
class AiBudgetService
{
    public static function limitFor(int $tenantId): ?float
    {
        $limit = AiUsageLimit::query()->ofTenant($tenantId)->first();

        if ($limit?->unlimited) {
            return null;
        }

        if ($limit?->monthly_limit_usd !== null) {
            return (float) $limit->monthly_limit_usd;
        }

        $default = config('noerd-agents.limits.monthly_usd');

        return is_numeric($default) ? (float) $default : null;
    }

    public static function spentThisMonth(int $tenantId): float
    {
        return (float) DB::table('noerd_ai_usages')
            ->join('noerd_ai_runs', 'noerd_ai_runs.id', '=', 'noerd_ai_usages.ai_run_id')
            ->where('noerd_ai_runs.tenant_id', $tenantId)
            ->where('noerd_ai_runs.started_at', '>=', now()->startOfMonth())
            ->sum('noerd_ai_usages.cost_usd');
    }

    public static function currentMonth(int $tenantId): AiBudgetMonth
    {
        return new AiBudgetMonth(self::spentThisMonth($tenantId), self::limitFor($tenantId), now());
    }

    public static function hasRemaining(int $tenantId): bool
    {
        $limit = self::limitFor($tenantId);

        return $limit === null || self::spentThisMonth($tenantId) < $limit;
    }

    /**
     * @throws AiBudgetExceededException
     */
    public static function ensureAvailable(int $tenantId): void
    {
        if (! self::hasRemaining($tenantId)) {
            throw new AiBudgetExceededException($tenantId);
        }
    }
}
