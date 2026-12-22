<?php

declare(strict_types=1);

namespace Noerd\Agents\Tests\Fixtures;

use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\HasTools;
use Laravel\Ai\Promptable;
use Noerd\Agents\Agents\Concerns\UsesResourceTools;
use Stringable;

class ZzToolAgent implements Agent, HasTools
{
    use Promptable;
    use UsesResourceTools;

    public function __construct(private readonly int $tenantId) {}

    public function instructions(): Stringable|string
    {
        return 'Keep the notes tidy.';
    }

    protected function agentTenantId(): int
    {
        return $this->tenantId;
    }
}
