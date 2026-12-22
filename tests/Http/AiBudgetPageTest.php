<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Mcp\Server\Tools\ExecuteTools;
use Laravel\Mcp\Server\Tools\ToolSearch;
use Noerd\Agents\Tests\Concerns\CreatesAiRuns;
use Noerd\Agents\Tests\TestCase;
use Noerd\Enums\Profile;
use Noerd\Helpers\TenantHelper;
use Noerd\Mcp\Servers\NoerdMcpServer;
use Noerd\Models\NoerdTenant;

uses(TestCase::class, RefreshDatabase::class, CreatesAiRuns::class);

beforeEach(function (): void {
    $this->travelTo('2026-06-16 00:00:00');
    config(['noerd-agents.limits.monthly_usd' => 100]);

    $this->user = actingAsNoerdUserForApp('ZZRUNS', profile: Profile::Admin);
    $this->tenantId = (int) $this->user->selected_tenant_id;
    $this->spend = fn(int $tenantId, float $cost) => $this->zzAiRun($tenantId, usages: [['total_tokens' => 1, 'cost_usd' => $cost]]);
});

it('is closed to a person who is no admin', function (): void {
    actingAsNoerdUserForApp('ZZRUNS');

    $this->get(route('noerd-agents.ai-budget'))->assertForbidden();
});

it('shows the own spending of the month against the day it is', function (float $spent, string $status): void {
    ($this->spend)($this->tenantId, $spent);
    ($this->spend)(NoerdTenant::factory()->create()->id, 500.0);

    $this->get(route('noerd-agents.ai-budget'))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->component('noerd-agents/AiBudget')
            ->where('status', $status)
            ->where('usedPercent', (int) $spent)
            ->where('elapsedPercent', 50)
            ->where('day', 16)
            ->where('days', 30)
            ->where('runsLink.url', fn(string $url): bool => str_contains(urldecode($url), 'filter[started_from]=2026-06-01')));

    expect(TenantHelper::getSelectedApp())->toBe(TenantHelper::SETUP_APP);
})->with([
    'below the pace' => [40.0, 'within_pace'],
    'over the pace' => [60.0, 'over_pace'],
    'used up' => [100.0, 'used_up'],
]);

it('shows the spending alone while there is no limit', function (): void {
    config(['noerd-agents.limits.monthly_usd' => null]);
    ($this->spend)($this->tenantId, 12.5);

    $this->get(route('noerd-agents.ai-budget'))->assertInertia(fn(Assert $page) => $page
        ->where('status', 'unlimited')
        ->where('spent', fn(string $spent): bool => str_contains($spent, '12'))
        ->where('usedPercent', null)
        ->where('limit', null));
});

it('answers the same figures over MCP', function (): void {
    ($this->spend)($this->tenantId, 60.0);

    $response = NoerdMcpServer::tool(new ExecuteTools(new ToolSearch([]), 25), ['calls' => [['name' => 'ai_budget_current_month', 'arguments' => []]]]);
    $content = (fn(): array => $this->response->toArray())->call($response);
    $result = json_decode($content['result']['content'][0]['text'], true)['results'][0];

    expect($result['isError'])->toBeFalse()
        ->and(json_decode($result['content'][0]['text'], true))->toMatchArray([
            'status' => 'over_pace',
            'spent_usd' => 60,
            'limit_usd' => 100,
            'allowance_until_now_usd' => 50,
            'resets_on' => '2026-07-01',
        ]);
});
