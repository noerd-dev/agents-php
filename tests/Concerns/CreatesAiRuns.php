<?php

declare(strict_types=1);

namespace Noerd\Agents\Tests\Concerns;

use Noerd\Agents\Enums\AiRunStatus;
use Noerd\Agents\Models\AiRun;
use Noerd\Agents\Models\AiUsage;

trait CreatesAiRuns
{
    /**
     * @param  array<string, mixed>  $attributes
     * @param  list<array<string, mixed>>  $usages
     */
    protected function zzAiRun(int $tenantId, array $attributes = [], array $usages = []): AiRun
    {
        $run = inTenant($tenantId, fn(): AiRun => AiRun::query()->create([
            'tenant_id' => $tenantId,
            'status' => AiRunStatus::Completed,
            'started_at' => now(),
            ...$attributes,
        ]));

        foreach ($usages as $usage) {
            AiUsage::query()->create(['ai_run_id' => $run->id, ...$usage]);
        }

        return $run;
    }
}
