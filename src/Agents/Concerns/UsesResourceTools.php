<?php

declare(strict_types=1);

namespace Noerd\Agents\Agents\Concerns;

use Noerd\Agents\Services\AgentToolsService;

/**
 * An agent that works with records through the tools its registration names, as its agent user.
 */
trait UsesResourceTools
{
    abstract protected function agentTenantId(): int;

    public function tools(): iterable
    {
        return app(AgentToolsService::class)->for(static::class, $this->agentTenantId());
    }
}
