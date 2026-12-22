<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Noerd\Agents\Models\AiToolCall;
use Noerd\Agents\Tests\TestCase;
use Noerd\Models\NoerdTenant;

uses(TestCase::class, RefreshDatabase::class);

it('deletes the tool calls of every tenant that are older than the retention', function (array $options, array $kept): void {
    config(['noerd-agents.tool_calls.retention_days' => 30]);

    foreach (['today' => 0, 'last week' => 7, 'last quarter' => 90] as $tool => $days) {
        $tenantId = NoerdTenant::factory()->create()->id;
        inTenant($tenantId, fn() => AiToolCall::query()->forceCreate([
            'tenant_id' => $tenantId,
            'agent' => 'ZzToolAgent',
            'tool' => $tool,
            'status' => AiToolCall::STATUS_OK,
            'created_at' => now()->subDays($days),
        ]));
    }

    $this->artisan('noerd-agents:prune-tool-calls', $options)->assertSuccessful();

    expect(AiToolCall::query()->acrossTenants()->orderBy('id')->pluck('tool')->all())->toBe($kept);
})->with([
    'the configured retention' => [[], ['today', 'last week']],
    'the days of the call' => [['--days' => 3], ['today']],
]);
