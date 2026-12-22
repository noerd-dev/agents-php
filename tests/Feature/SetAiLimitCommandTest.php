<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Noerd\Agents\Models\AiUsageLimit;
use Noerd\Agents\Services\AiBudgetService;
use Noerd\Agents\Tests\TestCase;
use Noerd\Models\NoerdTenant;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function (): void {
    config(['noerd-agents.limits.monthly_usd' => 5]);
    $this->tenant = NoerdTenant::factory()->create();
    $this->other = NoerdTenant::factory()->create();
});

it('sets, lifts and returns the budget of one tenant', function (): void {
    $this->artisan('noerd-agents:set-limit', ['tenant' => $this->tenant->id, 'usd' => '12.50'])->expectsOutputToContain('12.50 USD')->assertSuccessful();
    expect(AiBudgetService::limitFor($this->tenant->id))->toBe(12.5);

    $this->artisan('noerd-agents:set-limit', ['tenant' => $this->tenant->id, '--unlimited' => true])->expectsOutputToContain('no limit')->assertSuccessful();
    expect(AiBudgetService::limitFor($this->tenant->id))->toBeNull();

    $this->artisan('noerd-agents:set-limit', ['tenant' => $this->tenant->id, 'usd' => '0'])->assertSuccessful();
    expect(AiBudgetService::limitFor($this->tenant->id))->toBe(0.0)
        ->and(AiUsageLimit::query()->acrossTenants()->count())->toBe(1);

    $this->artisan('noerd-agents:set-limit', ['tenant' => $this->other->id, 'usd' => '7'])->assertSuccessful();
    $this->artisan('noerd-agents:set-limit', ['tenant' => $this->tenant->id, '--default' => true])->expectsOutputToContain('5.00 USD')->assertSuccessful();
    expect(AiBudgetService::limitFor($this->tenant->id))->toBe(5.0)
        ->and(AiBudgetService::limitFor($this->other->id))->toBe(7.0);
});

it('refuses what names no tenant or not exactly one limit', function (array $arguments): void {
    $this->artisan('noerd-agents:set-limit', ['tenant' => $this->tenant->id, ...$arguments])->assertFailed();

    expect(AiUsageLimit::query()->acrossTenants()->count())->toBe(0);
})->with([
    'an unknown tenant' => [['tenant' => 999999, 'usd' => '5']],
    'no limit' => [[]],
    'two at once' => [['usd' => '5', '--unlimited' => true]],
    'a negative amount' => [['usd' => '-5']],
    'no number' => [['usd' => '1,50']],
]);
