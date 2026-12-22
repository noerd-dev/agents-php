<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Noerd\Agents\Models\AiUsage;
use Noerd\Agents\Tests\Concerns\CreatesAiRuns;
use Noerd\Agents\Tests\TestCase;
use Noerd\Models\NoerdTenant;

uses(TestCase::class, RefreshDatabase::class, CreatesAiRuns::class);

beforeEach(function (): void {
    config([
        'noerd-agents.pricing.models.zz' => ['zz-model' => ['input' => 1.0, 'output' => 2.0]],
        'noerd-agents.pricing.fallback' => ['input' => 10.0, 'output' => 50.0],
    ]);
    $this->travelTo('2026-03-15 12:00:00');
    $tenantId = NoerdTenant::factory()->create()->id;

    $this->usage = fn(string $startedAt = '2026-03-01 00:00:00', string $model = 'zz-model', ?float $cost = null): AiUsage => $this->zzAiRun(
        $tenantId,
        ['provider' => 'zz', 'model' => $model, 'started_at' => $startedAt],
        [['prompt_tokens' => 1_000_000, 'completion_tokens' => 1_000_000, 'total_tokens' => 2_000_000, 'cost_usd' => $cost]],
    )->usages()->sole();
});

it('prices the usages without a cost of the runs in its period', function (array $options, array $priced): void {
    $usages = collect(['2026-01-10', '2026-02-10', '2026-03-01'])->mapWithKeys(fn(string $day): array => [$day => ($this->usage)($day)]);

    $this->artisan('noerd-agents:recalculate-ai-costs', $options)
        ->expectsOutputToContain('Priced ' . count($priced) . ' AI usage(s).')
        ->assertSuccessful();

    expect($usages->filter(fn(AiUsage $usage): bool => $usage->fresh()->cost_usd !== null)->keys()->all())->toBe($priced)
        ->and((float) $usages['2026-03-01']->fresh()->cost_usd)->toBe(3.0);
})->with([
    'the current month by default' => [[], ['2026-03-01']],
    'since a day' => [['--since' => '2026-02-10'], ['2026-02-10', '2026-03-01']],
    'all' => [['--all' => true], ['2026-01-10', '2026-02-10', '2026-03-01']],
]);

it('prices every usage of a run, however many there are', function (): void {
    $usage = ($this->usage)();
    AiUsage::query()->insert(array_fill(0, 600, ['ai_run_id' => $usage->ai_run_id, 'prompt_tokens' => 1_000_000, 'completion_tokens' => 0, 'total_tokens' => 1_000_000]));

    $this->artisan('noerd-agents:recalculate-ai-costs')->expectsOutputToContain('Priced 601 AI usage(s).')->assertSuccessful();

    expect(AiUsage::query()->whereNull('cost_usd')->exists())->toBeFalse();
});

it('keeps the cost of a usage that was priced when it was logged', function (): void {
    $usage = ($this->usage)(cost: 7.5);

    $this->artisan('noerd-agents:recalculate-ai-costs')->expectsOutputToContain('Priced 0 AI usage(s).')->assertSuccessful();

    expect((float) $usage->fresh()->cost_usd)->toBe(7.5);
});

it('charges the fallback price for a model missing from the price table', function (): void {
    $usage = ($this->usage)(model: 'other-model');

    $this->artisan('noerd-agents:recalculate-ai-costs')->assertSuccessful();

    expect((float) $usage->fresh()->cost_usd)->toBe(60.0);
});

it('leaves a usage without a cost while neither its model nor a fallback has a price', function (): void {
    config(['noerd-agents.pricing.fallback' => null]);
    $usage = ($this->usage)(model: 'other-model');

    $this->artisan('noerd-agents:recalculate-ai-costs')->expectsOutputToContain('Priced 0 AI usage(s).')->assertSuccessful();

    expect($usage->fresh()->cost_usd)->toBeNull();
});
