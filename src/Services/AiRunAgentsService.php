<?php

declare(strict_types=1);

namespace Noerd\Agents\Services;

use Noerd\Agents\Models\AiRun;

/**
 * The agents that ran in the tenant, read from the runs, as the options of the run list's agent filter.
 */
final class AiRunAgentsService
{
    /**
     * @return array<string, string>
     */
    public function options(): array
    {
        return AiRun::query()
            ->whereNotNull('agent')
            ->distinct()
            ->orderBy('agent')
            ->pluck('agent', 'agent')
            ->all();
    }
}
