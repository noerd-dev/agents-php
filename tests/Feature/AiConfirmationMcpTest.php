<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Laravel\Mcp\Server\Tools\ExecuteTools;
use Laravel\Mcp\Server\Tools\ToolSearch;
use Noerd\Agents\Confirmations\AiConfirmationRegistryService;
use Noerd\Agents\Data\ReviewForm;
use Noerd\Agents\Enums\AiConfirmationStatus;
use Noerd\Agents\Models\AiRun;
use Noerd\Agents\Tests\Concerns\CreatesAiRuns;
use Noerd\Agents\Tests\Concerns\InteractsWithReviewFixtures;
use Noerd\Agents\Tests\Fixtures\ZzGivenFormHandler;
use Noerd\Agents\Tests\Fixtures\ZzOtherScopeHandler;
use Noerd\Agents\Tests\Fixtures\ZzRunHandler;
use Noerd\Agents\Tests\TestCase;
use Noerd\Helpers\AccessHelper;
use Noerd\Helpers\NoerdAuth;
use Noerd\Mcp\Servers\NoerdMcpServer;
use Noerd\Models\NoerdUser;

uses(TestCase::class, RefreshDatabase::class, CreatesAiRuns::class, InteractsWithReviewFixtures::class);

/**
 * The decoded answer of a catalog tool, or its refusal under `error`.
 *
 * @param  array<string, mixed>  $arguments
 */
function zzMcpAnswer(string $tool, array $arguments): array
{
    $response = NoerdMcpServer::tool(new ExecuteTools(new ToolSearch([]), 25), ['calls' => [['name' => $tool, 'arguments' => $arguments]]]);
    $content = (fn(): array => $this->response->toArray())->call($response);
    $result = json_decode($content['result']['content'][0]['text'], true)['results'][0];
    $text = $result['content'][0]['text'];

    return $result['isError'] ? ['error' => $text] : json_decode($text, true);
}

beforeEach(function (): void {
    $user = NoerdUser::factory()->withExampleTenant()->create();
    $this->actingAs($user, NoerdAuth::GUARD);
    $this->tenantId = $user->selected_tenant_id;

    $aiConfirmationRegistryService = app(AiConfirmationRegistryService::class);
    $aiConfirmationRegistryService->register(ZzRunHandler::class);
    $aiConfirmationRegistryService->register(ZzOtherScopeHandler::class);
    $aiConfirmationRegistryService->register(ZzGivenFormHandler::class);

    $this->zzReviewFixtures();
});

afterEach(function (): void {
    $this->zzForgetReviewFixtures();
});

it('shows a client the values it would approve, as the review form does', function (): void {
    $proposal = $this->zzProposal($this->tenantId);

    $answer = zzMcpAnswer('get_ai_confirmation', ['id' => $proposal->id]);

    expect($answer['record'])->toBe(['provider' => 'anthropic', 'note' => null, 'email' => null, 'billingAddress' => ['locality' => null]])
        ->and($answer['details'])->toHaveKey('Zz Origin', 'Runs cannot be edited here.')
        ->and($answer['review_url'])->toBe(route('noerd-agents.ai-confirmations.edit', ['modelId' => $proposal->id], absolute: false));
});

it('shows the facts of a proposal without a form', function (): void {
    $proposal = $this->zzProposal($this->tenantId, ZzOtherScopeHandler::class, ['note' => 'nothing to edit']);

    $answer = zzMcpAnswer('get_ai_confirmation', ['id' => $proposal->id]);

    expect($answer['record'])->toBeNull()
        ->and($answer['details'])->toContain('nothing to edit');
});

it('keeps the stored values of a record from a client that may not read it', function (): void {
    $run = $this->zzAiRun($this->tenantId, ['provider' => 'zz-stored-value']);
    app()->instance(ZzGivenFormHandler::class, new ZzGivenFormHandler(new ReviewForm('zz-agents::zz-run-review', AiRun::class, ['note' => 'Zz'], modelId: $run->id)));
    $proposal = $this->zzProposal($this->tenantId, ZzGivenFormHandler::class);

    expect(zzMcpAnswer('get_ai_confirmation', ['id' => $proposal->id])['record']['provider'])->toBe('zz-stored-value');

    Gate::define(AccessHelper::OBJECT_READ_GATE, fn(NoerdUser $user, string $modelClass): bool => $modelClass !== AiRun::class);

    expect(zzMcpAnswer('get_ai_confirmation', ['id' => $proposal->id])['record'])->toBeNull();
});

it('approves with a correction and refuses the second decision', function (): void {
    $proposal = $this->zzProposal($this->tenantId);

    expect(zzMcpAnswer('approve_ai_confirmation', ['id' => $proposal->id, 'record' => ['provider' => 'openai']]))->not->toHaveKey('error')
        ->and($proposal->fresh()->status)->toBe(AiConfirmationStatus::Approved)
        ->and($proposal->fresh()->payload['provider'])->toBe('openai')
        ->and(zzMcpAnswer('reject_ai_confirmation', ['id' => $proposal->id])['error'])->toContain('already been decided')
        ->and($proposal->fresh()->status)->toBe(AiConfirmationStatus::Approved);
});
