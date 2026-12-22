<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Noerd\Agents\Exceptions\AiBudgetExceededException;
use Noerd\Agents\Models\AiRun;
use Noerd\Agents\Models\AiUsageLimit;
use Noerd\Agents\Services\AiBudgetService;
use Noerd\Agents\Services\AiRunLoggerService;
use Noerd\Agents\Tests\Concerns\CreatesAiRuns;
use Noerd\Agents\Tests\TestCase;
use Noerd\Helpers\NoerdAuth;
use Noerd\Models\NoerdTenant;
use Noerd\Models\NoerdUser;

uses(TestCase::class, RefreshDatabase::class, CreatesAiRuns::class);

beforeEach(function (): void {
    $this->user = NoerdUser::factory()->withExampleTenant()->create();
    $this->actingAs($this->user, NoerdAuth::GUARD);
    $this->tenantId = (int) $this->user->selected_tenant_id;

    config(['noerd-agents.limits.monthly_usd' => null]);

    $this->spend = fn(int $tenantId, float $cost, ?Carbon $startedAt = null): AiRun => $this->zzAiRun($tenantId, ['started_at' => $startedAt ?? now()], [['total_tokens' => 2, 'cost_usd' => $cost]]);
});

it('has no limit without a default and without an own limit', function (): void {
    ($this->spend)($this->tenantId, 1000.0);

    expect(AiBudgetService::limitFor($this->tenantId))->toBeNull()
        ->and(AiBudgetService::hasRemaining($this->tenantId))->toBeTrue();
});

it('applies the default limit of the config', function (): void {
    config(['noerd-agents.limits.monthly_usd' => '5']);

    ($this->spend)($this->tenantId, 4.99);

    expect(AiBudgetService::limitFor($this->tenantId))->toBe(5.0)
        ->and(AiBudgetService::hasRemaining($this->tenantId))->toBeTrue();

    ($this->spend)($this->tenantId, 0.01);

    expect(AiBudgetService::hasRemaining($this->tenantId))->toBeFalse();
});

it('prefers the own limit of the tenant over the default', function (): void {
    config(['noerd-agents.limits.monthly_usd' => 5]);
    AiUsageLimit::create(['tenant_id' => $this->tenantId, 'monthly_limit_usd' => 20]);

    ($this->spend)($this->tenantId, 10.0);

    expect(AiBudgetService::limitFor($this->tenantId))->toBe(20.0)
        ->and(AiBudgetService::hasRemaining($this->tenantId))->toBeTrue();
});

it('lifts the limit for an unlimited tenant', function (): void {
    config(['noerd-agents.limits.monthly_usd' => 5]);
    AiUsageLimit::create(['tenant_id' => $this->tenantId, 'monthly_limit_usd' => 1, 'unlimited' => true]);

    ($this->spend)($this->tenantId, 100.0);

    expect(AiBudgetService::limitFor($this->tenantId))->toBeNull()
        ->and(AiBudgetService::hasRemaining($this->tenantId))->toBeTrue();
});

it('counts only the runs of the current month', function (): void {
    $this->travelTo('2026-03-15 12:00:00');
    config(['noerd-agents.limits.monthly_usd' => 5]);

    ($this->spend)($this->tenantId, 50.0, Carbon::parse('2026-02-28 23:59:59'));
    ($this->spend)($this->tenantId, 1.5);

    expect(AiBudgetService::spentThisMonth($this->tenantId))->toBe(1.5)
        ->and(AiBudgetService::hasRemaining($this->tenantId))->toBeTrue();
});

it('counts only the runs of the tenant', function (): void {
    config(['noerd-agents.limits.monthly_usd' => 5]);
    $other = NoerdTenant::factory()->create();

    ($this->spend)($other->id, 50.0);

    expect(AiBudgetService::spentThisMonth($this->tenantId))->toBe(0.0)
        ->and(AiBudgetService::hasRemaining($this->tenantId))->toBeTrue()
        ->and(AiBudgetService::hasRemaining($other->id))->toBeFalse();
});

it('starts no run once the budget is used up', function (): void {
    config(['noerd-agents.limits.monthly_usd' => 1]);
    ($this->spend)($this->tenantId, 1.0);
    $called = false;

    expect(fn() => AiRunLoggerService::track('ZzAgent', function () use (&$called): void {
        $called = true;
    }))->toThrow(AiBudgetExceededException::class)
        ->and($called)->toBeFalse()
        ->and(AiRun::query()->count())->toBe(1);
});
