<?php

declare(strict_types=1);

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Noerd\Agents\Confirmations\AiConfirmationRegistryService;
use Noerd\Agents\Confirmations\AiConfirmationService;
use Noerd\Agents\Enums\AiConfirmationStatus;
use Noerd\Agents\Models\AiRun;
use Noerd\Agents\Tests\Concerns\InteractsWithReviewFixtures;
use Noerd\Agents\Tests\Fixtures\ZzGuardedHandler;
use Noerd\Agents\Tests\Fixtures\ZzOtherScopeHandler;
use Noerd\Agents\Tests\Fixtures\ZzRunHandler;
use Noerd\Agents\Tests\TestCase;
use Noerd\Helpers\NoerdAuth;
use Noerd\Resources\ResourceContext;
use Noerd\Resources\ResourceGateway;
use Symfony\Component\HttpKernel\Exception\HttpException;

uses(TestCase::class, RefreshDatabase::class, InteractsWithReviewFixtures::class);

beforeEach(function (): void {
    $aiConfirmationRegistryService = app(AiConfirmationRegistryService::class);
    $aiConfirmationRegistryService->register(ZzRunHandler::class);
    $aiConfirmationRegistryService->register(ZzOtherScopeHandler::class);
    $aiConfirmationRegistryService->register(ZzGuardedHandler::class);
    $this->zzReviewFixtures();

    $this->user = actingAsNoerdUserForApp('ZZDECIDE');
});

afterEach(function (): void {
    $this->zzForgetReviewFixtures();
});

it('refuses a read-only user to approve or reject on the review page', function (string $handler, array $payload): void {
    allowOnlyReading();
    $proposal = $this->zzProposal($this->user->selected_tenant_id, $handler, $payload);

    $this->get(route('noerd-agents.ai-confirmations.edit', ['modelId' => $proposal->id]))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page->where('review.confirmation.mayDecide', false));

    $this->postJson(route('noerd-agents.ai-confirmations.edit.tool', ['modelId' => $proposal->id, 'tool' => 'approve']), ['record' => $payload], $this->zzFrame())->assertForbidden();
    $this->postJson(route('noerd-agents.ai-confirmations.edit.tool', ['modelId' => $proposal->id, 'tool' => 'reject']), [], $this->zzFrame())->assertForbidden();

    expect($proposal->fresh()->status)->toBe(AiConfirmationStatus::Pending)
        ->and(AiRun::query()->acrossTenants()->count())->toBe(0);
})->with([
    'with a review form (create permission on its model)' => [ZzRunHandler::class, ['provider' => 'anthropic']],
    'without a form (write permission on the subject)' => [ZzOtherScopeHandler::class, ['note' => 'x']],
]);

it('refuses a read-only user to decide through the service', function (): void {
    allowOnlyReading();
    $proposal = $this->zzProposal($this->user->selected_tenant_id);
    $aiConfirmationService = app(AiConfirmationService::class);

    expect(fn() => $aiConfirmationService->approve($proposal, $this->user->id))->toThrow(AuthorizationException::class)
        ->and(fn() => $aiConfirmationService->reject($proposal, $this->user->id))->toThrow(AuthorizationException::class)
        ->and($proposal->fresh()->status)->toBe(AiConfirmationStatus::Pending)
        ->and($proposal->fresh()->error)->toBeNull()
        ->and(AiRun::query()->acrossTenants()->count())->toBe(0);
});

it('asks the handler that names its own decision rule', function (bool $allowed, int $status, AiConfirmationStatus $decision): void {
    app()->instance(ZzGuardedHandler::class, new ZzGuardedHandler($allowed));
    $proposal = $this->zzProposal($this->user->selected_tenant_id, ZzGuardedHandler::class);

    $this->postJson(route('noerd-agents.ai-confirmations.edit.tool', ['modelId' => $proposal->id, 'tool' => 'approve']), [], $this->zzFrame())->assertStatus($status);

    expect($proposal->fresh()->status)->toBe($decision);
})->with([
    'refused' => [false, 403, AiConfirmationStatus::Pending],
    'allowed' => [true, 200, AiConfirmationStatus::Approved],
]);

it('never lets a person decide a proposal of another tenant', function (): void {
    $proposal = $this->zzProposal(createNoerdUserForApp('ZZDECIDE')->selected_tenant_id, ZzOtherScopeHandler::class);
    $aiConfirmationService = app(AiConfirmationService::class);

    expect($aiConfirmationService->mayDecide($proposal))->toBeFalse()
        ->and(fn() => $aiConfirmationService->approve($proposal))->toThrow(AuthorizationException::class)
        ->and(fn() => $aiConfirmationService->reject($proposal))->toThrow(AuthorizationException::class)
        ->and($proposal->fresh()->status)->toBe(AiConfirmationStatus::Pending);
});

it('decides over MCP as the person, with the same rules', function (): void {
    $context = new ResourceContext((int) $this->user->selected_tenant_id, ResourceContext::MCP, user: NoerdAuth::user());
    $gateway = app(ResourceGateway::class);
    $approved = $this->zzProposal($this->user->selected_tenant_id);
    $rejected = $this->zzProposal($this->user->selected_tenant_id);

    expect(fn() => $gateway->act('ai_confirmation', 'approve_ai_confirmation', $context, $approved->id, ['record' => ['provider' => '']]))
        ->toThrow(ValidationException::class);

    $gateway->act('ai_confirmation', 'approve_ai_confirmation', $context, $approved->id, ['record' => ['provider' => 'openai']]);
    $gateway->act('ai_confirmation', 'reject_ai_confirmation', $context, $rejected->id);

    expect($approved->fresh()->status)->toBe(AiConfirmationStatus::Approved)
        ->and(AiRun::query()->acrossTenants()->pluck('provider')->all())->toBe(['openai'])
        ->and($rejected->fresh()->status)->toBe(AiConfirmationStatus::Rejected);

    app()->instance(ZzGuardedHandler::class, new ZzGuardedHandler(allowed: false));
    $guarded = $this->zzProposal($this->user->selected_tenant_id, ZzGuardedHandler::class);

    expect(fn() => $gateway->act('ai_confirmation', 'approve_ai_confirmation', $context, $guarded->id))->toThrow(HttpException::class)
        ->and(fn() => $gateway->act('ai_confirmation', 'reject_ai_confirmation', $context, $guarded->id))->toThrow(HttpException::class)
        ->and($guarded->fresh()->status)->toBe(AiConfirmationStatus::Pending);
});
