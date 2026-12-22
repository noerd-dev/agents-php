<?php

declare(strict_types=1);

namespace Noerd\Agents\Commands;

use Illuminate\Console\Command;
use Noerd\Agents\Models\AiToolCall;

class PruneToolCallsCommand extends Command
{
    protected $signature = 'noerd-agents:prune-tool-calls {--days= : Retention in days (default config noerd-agents.tool_calls.retention_days)}';

    protected $description = 'Delete logged tool calls of agents older than the retention';

    public function handle(): int
    {
        $days = max(1, (int) ($this->option('days') ?: config('noerd-agents.tool_calls.retention_days', 90)));

        $deleted = AiToolCall::query()
            ->acrossTenants()
            ->where('created_at', '<', now()->subDays($days))
            ->delete();

        $this->info("Deleted {$deleted} tool call(s) older than {$days} days.");

        return self::SUCCESS;
    }
}
