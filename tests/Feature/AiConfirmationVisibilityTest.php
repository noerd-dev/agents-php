<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Inertia\Testing\AssertableInertia as Assert;
use Noerd\Agents\Confirmations\AiConfirmationRegistryService;
use Noerd\Agents\Confirmations\AiConfirmationService;
use Noerd\Agents\Enums\AiConfirmationStatus;
use Noerd\Agents\Models\AiConfirmation;
use Noerd\Agents\Models\AiRun;
use Noerd\Agents\Tests\Concerns\InteractsWithReviewFixtures;
use Noerd\Agents\Tests\Concerns\ReadsListPages;
use Noerd\Agents\Tests\Fixtures\ZzGuardedHandler;
use Noerd\Agents\Tests\Fixtures\ZzOtherScopeHandler;
use Noerd\Agents\Tests\Fixtures\ZzRunHandler;
use Noerd\Agents\Tests\TestCase;
use Noerd\Helpers\AccessHelper;
use Noerd\Helpers\NoerdAuth;
use Noerd\Models\NoerdUser;
use Noerd\Resources\ResourceContext;
use Noerd\Resources\ResourceGateway;

uses(TestCase::class, RefreshDatabase::class, InteractsWithReviewFixtures::class, ReadsListPages::class);

beforeEach(function (): void {
    $aiConfirmationRegistryService = app(AiConfirmationRegistryService::class);
    $aiConfirmationRegistryService->register(ZzRunHandler::class);
    $aiConfirmationRegistryService->register(ZzOtherScopeHandler::class);
    $aiConfirmationRegistryService->register(ZzGuardedHandler::class);
    $this->zzReviewFixtures();

    $this->user = actingAsNoerdUserForApp('ZZSEE');
    $this->tenantId = (int) $this->user->selected_tenant_id;

    $this->refuse = function (string ...$gates): void {
        foreach ($gates as $gate) {
            Gate::define($gate, fn(NoerdUser $user, string $modelClass): bool => $modelClass !== AiRun::class);
        }
    };
});

afterEach(function (): void {
    $this->zzForgetReviewFixtures();
});

it('hides a proposal from a person who may neither read its records nor decide it', function (): void {
    app()->instance(ZzGuardedHandler::class, new ZzGuardedHandler(allowed: false));
    $hidden = $this->zzProposal($this->tenantId, ZzGuardedHandler::class);
    $gateway = app(ResourceGateway::class);
    $context = new ResourceContext($this->tenantId, ResourceContext::MCP, user: NoerdAuth::user());

    ($this->refuse)(AccessHelper::OBJECT_READ_GATE, AccessHelper::OBJECT_CREATE_GATE, AccessHelper::OBJECT_WRITE_GATE);

    expect($this->zzListedIds('noerd-agents.ai-confirmations.index'))->toBe([])
        ->and(app(AiConfirmationService::class)->pendingCount($this->tenantId))->toBe(0)
        ->and($gateway->list('ai_confirmation', $context)->total())->toBe(0);

    $this->get(route('noerd-agents.ai-confirmations.edit', ['modelId' => $hidden->id]))->assertNotFound();
    $this->postJson(route('noerd-agents.ai-confirmations.edit.tool', ['modelId' => $hidden->id, 'tool' => 'reject']), [], $this->zzFrame())->assertNotFound();

    expect(fn() => $gateway->get('ai_confirmation', $context, $hidden->id))->toThrow(ModelNotFoundException::class)
        ->and($hidden->fresh()->status)->toBe(AiConfirmationStatus::Pending);
});

it('shows a reader the proposals he may not decide', function (): void {
    allowOnlyReading();
    $proposal = $this->zzProposal($this->tenantId);

    expect($this->zzListedIds('noerd-agents.ai-confirmations.index'))->toBe([$proposal->id])
        ->and(app(AiConfirmationService::class)->mayDecide($proposal))->toBeFalse();
});

it('shows a person who may only decide the open proposals and the ones decided by him', function (): void {
    ($this->refuse)(AccessHelper::OBJECT_READ_GATE);
    $open = $this->zzProposal($this->tenantId);
    AiConfirmation::factory()->ofType(ZzRunHandler::type())->approved()->create(['tenant_id' => $this->tenantId]);

    expect($this->zzListedIds('noerd-agents.ai-confirmations.index', ['filter' => ['confirmation_status' => 'all']]))->toBe([$open->id]);

    $this->postJson(route('noerd-agents.ai-confirmations.edit.tool', ['modelId' => $open->id, 'tool' => 'approve']), ['record' => ['provider' => 'openai']], $this->zzFrame())->assertOk();

    expect($open->fresh()->status)->toBe(AiConfirmationStatus::Approved)
        ->and($this->zzListedIds('noerd-agents.ai-confirmations.index', ['filter' => ['confirmation_status' => 'all']]))->toBe([$open->id]);
});

it('counts and pages only what the person sees', function (): void {
    app()->instance(ZzGuardedHandler::class, new ZzGuardedHandler(allowed: false));
    $visible = array_map(fn(): int => $this->zzProposal($this->tenantId)->id, range(1, 3));
    array_map(fn() => $this->zzProposal($this->tenantId, ZzGuardedHandler::class), range(1, 3));
    ($this->refuse)(AccessHelper::OBJECT_READ_GATE);

    $page = app(ResourceGateway::class)->list('ai_confirmation', new ResourceContext($this->tenantId, ResourceContext::MCP, user: NoerdAuth::user()), ['per_page' => 2]);

    expect($page->total())->toBe(3)
        ->and($page->count())->toBe(2)
        ->and(app(AiConfirmationService::class)->pendingCount($this->tenantId))->toBe(3)
        ->and($this->zzListedIds('noerd-agents.ai-confirmations.index'))->toEqualCanonicalizing($visible);
});

it('keeps the proposal to decide first from a person who may not see it', function (): void {
    app()->instance(ZzGuardedHandler::class, new ZzGuardedHandler(allowed: true));
    $subject = AiRun::query()->create(['tenant_id' => $this->tenantId, 'status' => 'completed']);
    $prerequisite = $this->zzProposal($this->tenantId, subject: $subject);
    $dependent = $this->zzProposal($this->tenantId, ZzGuardedHandler::class, subject: $subject);

    $shown = fn(bool $shown) => $this->get(route('noerd-agents.ai-confirmations.edit', ['modelId' => $dependent->id]))
        ->assertInertia(fn(Assert $page) => $shown
            ? $page->has('review.confirmation.prerequisite.url')
            : $page->where('review.confirmation.prerequisite', null));

    $shown(true);
    ($this->refuse)(AccessHelper::OBJECT_READ_GATE, AccessHelper::OBJECT_CREATE_GATE);
    $shown(false);

    expect($dependent->fresh()->depends_on_id)->toBe($prerequisite->id);
});

it('narrows nothing for a job without a signed-in person', function (): void {
    ($this->refuse)(AccessHelper::OBJECT_READ_GATE, AccessHelper::OBJECT_CREATE_GATE, AccessHelper::OBJECT_WRITE_GATE);
    $proposal = $this->zzProposal($this->tenantId);
    NoerdAuth::guard()->logout();
    $aiConfirmationService = app(AiConfirmationService::class);

    expect($aiConfirmationService->pendingCount($this->tenantId))->toBe(1)
        ->and($aiConfirmationService->approve($proposal)->status)->toBe(AiConfirmationStatus::Approved);
});
