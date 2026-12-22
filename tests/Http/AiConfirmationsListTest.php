<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use Noerd\Agents\Confirmations\AiConfirmationRegistryService;
use Noerd\Agents\Enums\AiConfirmationStatus;
use Noerd\Agents\Models\AiConfirmation;
use Noerd\Agents\Tests\Concerns\CreatesAiRuns;
use Noerd\Agents\Tests\Concerns\InteractsWithReviewFixtures;
use Noerd\Agents\Tests\Concerns\ReadsListPages;
use Noerd\Agents\Tests\Fixtures\ZzOtherScopeHandler;
use Noerd\Agents\Tests\Fixtures\ZzOwnScreenHandler;
use Noerd\Agents\Tests\Fixtures\ZzRunHandler;
use Noerd\Agents\Tests\TestCase;
use Noerd\Helpers\NoerdAuth;
use Noerd\Models\NoerdTenant;
use Noerd\Models\NoerdUser;

uses(TestCase::class, RefreshDatabase::class, CreatesAiRuns::class, InteractsWithReviewFixtures::class, ReadsListPages::class);

beforeEach(function (): void {
    $user = NoerdUser::factory()->withExampleTenant()->create();
    $this->actingAs($user, NoerdAuth::GUARD);
    $this->tenantId = $user->selected_tenant_id;

    $aiConfirmationRegistryService = app(AiConfirmationRegistryService::class);
    $aiConfirmationRegistryService->register(ZzRunHandler::class);
    $aiConfirmationRegistryService->register(ZzOtherScopeHandler::class);
});

it('lists the open proposals by default and the rest through the status filter', function (): void {
    $open = $this->zzProposal($this->tenantId, payload: ['provider' => 'open']);
    $approved = AiConfirmation::factory()->ofType(ZzRunHandler::type(), ['provider' => 'decided'])->approved()->create(['tenant_id' => $this->tenantId]);

    $this->get(route('noerd-agents.ai-confirmations.index'))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page->component('noerd-agents/AiConfirmationsList'))
        ->assertSee('Record run for open')
        ->assertDontSee('Record run for decided');

    expect($this->zzListedIds('noerd-agents.ai-confirmations.index'))->toBe([$open->id])
        ->and($this->zzListedIds('noerd-agents.ai-confirmations.index', ['filter' => ['confirmation_status' => 'approved']]))->toBe([$approved->id])
        ->and($this->zzListedIds('noerd-agents.ai-confirmations.index', ['filter' => ['confirmation_status' => 'all']]))->toEqualCanonicalizing([$open->id, $approved->id]);
});

it('narrows the list to one scope when asked and shows every scope otherwise', function (): void {
    $zz = $this->zzProposal($this->tenantId);
    $zz2 = $this->zzProposal($this->tenantId, ZzOtherScopeHandler::class, ['note' => 'in-zz2']);

    expect($this->zzListedIds('noerd-agents.ai-confirmations.index', ['scope' => 'zz']))->toBe([$zz->id])
        ->and($this->zzListedIds('noerd-agents.ai-confirmations.index', ['scope' => 'zz2']))->toBe([$zz2->id])
        ->and($this->zzListedIds('noerd-agents.ai-confirmations.index'))->toEqualCanonicalizing([$zz->id, $zz2->id]);
});

it('lists the proposals of the own tenant only', function (): void {
    $this->zzProposal(NoerdTenant::factory()->create()->id);
    $own = $this->zzProposal($this->tenantId);

    expect($this->zzListedIds('noerd-agents.ai-confirmations.index'))->toBe([$own->id])
        ->and($this->zzListedIds('noerd-agents.ai-confirmations.index', ['filter' => ['confirmation_status' => 'all']]))->toBe([$own->id]);
});

it('shows the type and the source label the handler derives from the subject', function (): void {
    $subject = $this->zzAiRun($this->tenantId);
    $this->zzProposal($this->tenantId, subject: $subject);

    $this->get(route('noerd-agents.ai-confirmations.index'))
        ->assertSee('Run #' . $subject->id)
        ->assertSee('Record run');
});

it('offers no decision in the list, where the proposed values are not shown', function (): void {
    $this->zzProposal($this->tenantId);

    $list = $this->get(route('noerd-agents.ai-confirmations.index'))->inertiaProps('list');

    expect($list['bulkActions'] ?? [])->toBe([])
        ->and(json_encode($list, JSON_UNESCAPED_SLASHES))->not->toMatch('~ai-confirmations/\d+/(reject|actions)~');
});

it('opens a proposal on the review screen of its handler, else on the generic review', function (): void {
    Route::middleware('web')->get('zz-agents/own-review/{modelId}', fn(): string => 'zz')->name('zz.run-review');
    app('router')->getRoutes()->refreshNameLookups();
    app(AiConfirmationRegistryService::class)->register(ZzOwnScreenHandler::class);
    $own = $this->zzProposal($this->tenantId, ZzOwnScreenHandler::class);
    $generic = $this->zzProposal($this->tenantId);

    $links = array_column($this->get(route('noerd-agents.ai-confirmations.index'))->inertiaProps('list.rows'), 'link', 'id');

    expect($links[$own->id])->toBe(['url' => "/zz-agents/own-review/{$own->id}", 'modal' => true])
        ->and($links[$generic->id])->toBe(['url' => route('noerd-agents.ai-confirmations.edit', ['modelId' => $generic->id], absolute: false), 'modal' => true]);
});

it('puts a proposal to decide first above the one that waits for it, without hiding either', function (): void {
    $this->freezeSecond();
    $prerequisite = $this->zzProposal($this->tenantId);
    $dependent = AiConfirmation::factory()->ofType(ZzRunHandler::type())->dependingOn($prerequisite)->create(['tenant_id' => $this->tenantId]);

    expect($this->zzListedIds('noerd-agents.ai-confirmations.index'))->toBe([$prerequisite->id, $dependent->id]);
});

it('lists a proposal whose module is not installed, which can only be rejected', function (): void {
    $orphan = AiConfirmation::factory()->ofType('zz_gone', ['note' => 'Zz orphan'], 'zz', 'Zz orphan summary')->create([
        'tenant_id' => $this->tenantId,
        'subject_type' => 'Zz\\Missing\\Model',
        'subject_id' => 1,
    ]);
    $decide = fn(string $decision): string => route('noerd-agents.ai-confirmations.edit.tool', ['modelId' => $orphan->id, 'tool' => $decision]);

    expect($this->zzListedIds('noerd-agents.ai-confirmations.index'))->toBe([$orphan->id]);

    $this->get(route('noerd-agents.ai-confirmations.edit', ['modelId' => $orphan->id]))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->where('review.confirmation.summary', 'Zz orphan summary')
            ->where('review.confirmation.canApprove', false));

    $this->postJson($decide('approve'), ['record' => []], $this->zzFrame())->assertUnprocessable();
    expect($orphan->fresh()->status)->toBe(AiConfirmationStatus::Pending);

    $this->postJson($decide('reject'), [], $this->zzFrame())->assertOk();
    expect($orphan->fresh()->status)->toBe(AiConfirmationStatus::Rejected);
});
