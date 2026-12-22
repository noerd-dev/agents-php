<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use Noerd\Agents\Models\AiToolCall;
use Noerd\Agents\Tests\Concerns\CreatesAiRuns;
use Noerd\Agents\Tests\Concerns\ReadsListPages;
use Noerd\Agents\Tests\TestCase;
use Noerd\Enums\Profile;
use Noerd\Helpers\TenantHelper;
use Noerd\Models\NoerdTenant;
use Noerd\Services\PicklistRegistryService;

uses(TestCase::class, RefreshDatabase::class, CreatesAiRuns::class, ReadsListPages::class);

beforeEach(function (): void {
    $this->user = actingAsNoerdUserForApp('ZZRUNS', profile: Profile::Admin);
    $this->tenantId = (int) $this->user->selected_tenant_id;
});

describe('the runs', function (): void {
    it('are closed to a person who is no admin', function (): void {
        $run = $this->zzAiRun((int) actingAsNoerdUserForApp('ZZRUNS')->selected_tenant_id);

        $this->get(route('noerd-agents.ai-runs.index'))->assertForbidden();
        $this->get(route('noerd-agents.ai-runs.show', ['modelId' => $run->id]))->assertForbidden();
    });

    it('are listed in the setup area, the latest first', function (): void {
        $yesterday = $this->zzAiRun($this->tenantId, ['started_at' => now()->subDay()]);
        $today = $this->zzAiRun($this->tenantId);
        $lastWeek = $this->zzAiRun($this->tenantId, ['started_at' => now()->subWeek()]);

        expect($this->zzListedIds('noerd-agents.ai-runs.index'))->toBe([$today->id, $yesterday->id, $lastWeek->id])
            ->and(TenantHelper::getSelectedApp())->toBe(TenantHelper::SETUP_APP);
    });

    it('of another tenant stay out of the list, the detail and the agent filter', function (): void {
        $own = $this->zzAiRun($this->tenantId, ['agent' => 'ZzOwnAgent']);
        $foreign = $this->zzAiRun(NoerdTenant::factory()->create()->id, ['agent' => 'ZzForeignAgent']);

        expect($this->zzListedIds('noerd-agents.ai-runs.index'))->toBe([$own->id])
            ->and((app(PicklistRegistryService::class)->get('aiRunAgents'))())->toBe(['ZzOwnAgent' => 'ZzOwnAgent']);

        $this->get(route('noerd-agents.ai-runs.show', ['modelId' => $foreign->id]))->assertNotFound();
    });

    it('are narrowed by agent and by the days they started on', function (array $filters, array $agents): void {
        $runs = collect(['ZzJanuary' => '2026-01-31 23:59:59', 'ZzFebruary' => '2026-02-01 00:00:00', 'ZzMarch' => '2026-03-01 12:00:00'])
            ->map(fn(string $startedAt, string $agent): int => $this->zzAiRun($this->tenantId, ['agent' => $agent, 'started_at' => $startedAt])->id);

        expect($this->zzListedIds('noerd-agents.ai-runs.index', ['filter' => $filters]))
            ->toBe(array_map(fn(string $agent): int => $runs[$agent], $agents));
    })->with([
        'agent' => [['agent' => 'ZzFebruary'], ['ZzFebruary']],
        'from' => [['started_from' => '2026-02-01'], ['ZzMarch', 'ZzFebruary']],
        'until' => [['started_until' => '2026-01-31'], ['ZzJanuary']],
        'both' => [['started_from' => '2026-02-01', 'started_until' => '2026-02-28'], ['ZzFebruary']],
    ]);

    it('sum up the tokens and cost of their usages, the cost empty while none was priced', function (): void {
        $priced = $this->zzAiRun($this->tenantId, usages: [['total_tokens' => 1000, 'cost_usd' => 0.0021], ['total_tokens' => 500, 'cost_usd' => 0.0004]]);
        $unpriced = $this->zzAiRun($this->tenantId, usages: [['total_tokens' => 10, 'cost_usd' => null]]);

        $this->get(route('noerd-agents.ai-runs.show', ['modelId' => $priced->id]))
            ->assertInertia(fn(Assert $page) => $page->where('detail.record.total_tokens', 1500)->where('detail.record.cost_usd', 0.0025))
            ->assertSee('0.0025 USD');
        $this->get(route('noerd-agents.ai-runs.show', ['modelId' => $unpriced->id]))
            ->assertInertia(fn(Assert $page) => $page->where('detail.record.total_tokens', 10)->where('detail.record.cost_usd', null));
    });

    it('open to read, without a way to change or delete them', function (): void {
        $this->get(route('noerd-agents.ai-runs.show', ['modelId' => $this->zzAiRun($this->tenantId)->id]))
            ->assertOk()
            ->assertInertia(fn(Assert $page) => $page
                ->where('detail.page.canSave', false)
                ->where('detail.page.canDelete', false)
                ->where('detail.urls.save', null));

        expect(array_filter(['create', 'store', 'edit', 'update', 'destroy'], fn(string $operation): bool => Route::has("noerd-agents.ai-runs.{$operation}")))->toBe([]);
    });
});

describe('the tool calls of a run', function (): void {
    beforeEach(function (): void {
        $this->toolCall = fn(int $tenantId, int $runId, array $attributes = []): AiToolCall => inTenant($tenantId, fn(): AiToolCall => AiToolCall::query()->create([
            'tenant_id' => $tenantId,
            'ai_run_id' => $runId,
            'noerd_user_id' => $this->user->id,
            'agent' => 'ZzToolAgent',
            'tool' => 'create_zz_note',
            'status' => AiToolCall::STATUS_OK,
            ...$attributes,
        ]));
    });

    it('are counted on its tile and listed with the agent user and the refusal', function (): void {
        $this->user->update(['name' => 'Zz Agent User']);
        $run = $this->zzAiRun($this->tenantId);
        $first = ($this->toolCall)($this->tenantId, $run->id);
        $refused = ($this->toolCall)($this->tenantId, $run->id, ['status' => AiToolCall::STATUS_ERROR, 'message' => 'Zz refused.']);
        ($this->toolCall)($this->tenantId, $this->zzAiRun($this->tenantId)->id);

        $this->get(route('noerd-agents.ai-runs.show', ['modelId' => $run->id]))
            ->assertInertia(fn(Assert $page) => $page
                ->where('detail.form.relations.0.count', 2)
                ->where('detail.form.relations.0.url', route('noerd-agents.ai-tool-calls.index', ['ai_run_id' => $run->id], absolute: false)));

        expect($this->zzListedIds('noerd-agents.ai-tool-calls.index', ['ai_run_id' => $run->id]))->toBe([$first->id, $refused->id]);

        $this->get(route('noerd-agents.ai-tool-calls.index', ['ai_run_id' => $run->id]))
            ->assertSee('Zz Agent User')
            ->assertSee('Zz refused.');
    });

    it('open with their arguments, read-only', function (): void {
        $call = ($this->toolCall)($this->tenantId, $this->zzAiRun($this->tenantId)->id, ['arguments' => ['title' => 'Zz Größe']]);

        $this->get(route('noerd-agents.ai-tool-calls.show', ['modelId' => $call->id]))
            ->assertOk()
            ->assertInertia(fn(Assert $page) => $page
                ->where('detail.page.canSave', false)
                ->where('detail.record.arguments_json', fn(string $json): bool => json_decode($json, true) === ['title' => 'Zz Größe']));
    });

    it('stay hidden when the run belongs to another tenant', function (): void {
        $foreignTenantId = NoerdTenant::factory()->create()->id;
        $foreign = $this->zzAiRun($foreignTenantId);
        ($this->toolCall)($foreignTenantId, $foreign->id);

        expect($this->zzListedIds('noerd-agents.ai-tool-calls.index', ['ai_run_id' => $foreign->id]))->toBe([]);
    });

    it('are closed to a person who is no admin', function (): void {
        $run = $this->zzAiRun((int) actingAsNoerdUserForApp('ZZRUNS')->selected_tenant_id);

        $this->get(route('noerd-agents.ai-tool-calls.index', ['ai_run_id' => $run->id]))->assertForbidden();
    });
});
