<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Ai\Contracts\Providers\TextProvider;
use Laravel\Ai\Events\StepCompleted;
use Laravel\Ai\Gateway\StepResponse;
use Laravel\Ai\Responses\Data\FinishReason;
use Laravel\Ai\Responses\Data\Meta;
use Laravel\Ai\Responses\Data\ProviderToolCall;
use Laravel\Ai\Responses\Data\TextUsage;
use Laravel\Ai\Responses\Data\Usage;
use Laravel\Ai\Responses\EmbeddingsResponse;
use Laravel\Ai\Responses\StructuredTextResponse;
use Laravel\Ai\Responses\TextResponse;
use Noerd\Agents\Enums\AiRunStatus;
use Noerd\Agents\Models\AiRun;
use Noerd\Agents\Models\AiUsage;
use Noerd\Agents\Services\AiRunLoggerService;
use Noerd\Agents\Tests\Fixtures\ZzPinnedProviderAgent;
use Noerd\Agents\Tests\Fixtures\ZzToolAgent;
use Noerd\Agents\Tests\TestCase;
use Noerd\Helpers\NoerdAuth;
use Noerd\Models\NoerdTenant;
use Noerd\Models\NoerdUser;

uses(TestCase::class, RefreshDatabase::class);

function zzTextResponse(string $model = 'zz-model'): TextResponse
{
    return new TextResponse('42', new TextUsage(inputTokens: 100, outputTokens: 50), new Meta('zz', $model));
}

beforeEach(function (): void {
    config([
        'noerd-agents.pricing.models.zz' => ['zz-model' => ['input' => 1000.0, 'output' => 4000.0]],
        'noerd-agents.pricing.fallback' => ['input' => 10_000.0, 'output' => 50_000.0],
    ]);

    $this->user = NoerdUser::factory()->withExampleTenant()->create();
    $this->actingAs($this->user, NoerdAuth::GUARD);
});

it('logs a call with its agent, person, usage and cost and hands back the response', function (): void {
    $this->freezeSecond();
    $response = zzTextResponse();

    expect(AiRunLoggerService::track('Zz\\Agents\\ZzAgent', fn(): TextResponse => $response))->toBe($response);

    $run = AiRun::query()->sole();
    $usage = AiUsage::query()->sole();

    expect($run->status)->toBe(AiRunStatus::Completed)
        ->and($run->agent)->toBe('ZzAgent')
        ->and($run->provider)->toBe('zz')
        ->and($run->model)->toBe('zz-model')
        ->and($run->tenant_id)->toBe($this->user->selected_tenant_id)
        ->and($run->noerd_user_id)->toBe($this->user->id)
        ->and($run->started_at->equalTo(now()))->toBeTrue()
        ->and($run->finished_at->equalTo(now()))->toBeTrue()
        ->and($usage->ai_run_id)->toBe($run->id)
        ->and($usage->prompt_tokens)->toBe(100)
        ->and($usage->completion_tokens)->toBe(50)
        ->and($usage->total_tokens)->toBe(150)
        ->and((float) $usage->cost_usd)->toBe(0.3);
});

it('charges the fallback price for a model missing from the price table', function (): void {
    AiRunLoggerService::track('ZzAgent', fn(): TextResponse => zzTextResponse('zz-unknown'));

    expect((float) AiUsage::query()->sole()->cost_usd)->toBe(3.5);
});

it('records the usage of a structured response', function (): void {
    AiRunLoggerService::track('ZzAgent', fn(): StructuredTextResponse => new StructuredTextResponse(
        structured: ['total' => 1],
        text: '{"total":1}',
        usage: new TextUsage(inputTokens: 200, outputTokens: 20),
        meta: new Meta('zz', 'zz-model'),
    ));

    expect(AiRun::query()->sole()->model)->toBe('zz-model')
        ->and(AiUsage::query()->sole()->total_tokens)->toBe(220);
});

it('records the usage of embeddings', function (): void {
    AiRunLoggerService::track('ZzEmbeddings', fn(): EmbeddingsResponse => new EmbeddingsResponse([[0.1]], new Usage(inputTokens: 1000), new Meta('zz', 'zz-model')));

    expect(AiRun::query()->sole()->model)->toBe('zz-model')
        ->and(AiUsage::query()->sole()->total_tokens)->toBe(1000)
        ->and((float) AiUsage::query()->sole()->cost_usd)->toBe(1.0);
});

it('adds the fee of the provider tools a step used to its cost', function (): void {
    config(['noerd-agents.pricing.tools.zz' => ['web_search' => 0.01]]);
    $step = new StepResponse(
        text: 'Found.',
        toolCalls: [],
        finishReason: FinishReason::Stop,
        usage: new TextUsage(inputTokens: 100, outputTokens: 50),
        meta: new Meta('zz', 'zz-model'),
        providerToolCalls: [new ProviderToolCall('zz-1', 'server_tool_use', ['name' => 'web_search'])],
    );

    AiRunLoggerService::track(ZzToolAgent::class, fn() => event(
        new StepCompleted('zz', 1, new ZzToolAgent(1), Mockery::mock(TextProvider::class), 'zz-model', true, $step, 1.0),
    ));

    expect((float) AiUsage::query()->sole()->cost_usd)->toBe(0.31);
});

it('marks the run as failed without a usage when the call throws', function (): void {
    expect(fn() => AiRunLoggerService::track('ZzAgent', fn() => throw new RuntimeException('boom')))
        ->toThrow(RuntimeException::class, 'boom');

    $run = AiRun::query()->sole();

    expect($run->status)->toBe(AiRunStatus::Failed)
        ->and($run->finished_at)->not->toBeNull()
        ->and(AiUsage::query()->count())->toBe(0);
});

it('names the provider and model the agent class pins on a failed run', function (): void {
    config(['ai.default' => 'openai']);

    expect(fn() => AiRunLoggerService::track(ZzPinnedProviderAgent::class, fn() => throw new RuntimeException('unauthorized')))
        ->toThrow(RuntimeException::class);

    expect(AiRun::query()->sole())
        ->provider->toBe('anthropic')
        ->model->toBe('zz-pinned-model');
});

it('prefers an explicit provider and model over those the agent class pins', function (): void {
    AiRunLoggerService::track(ZzPinnedProviderAgent::class, fn() => null, provider: 'mistral', model: 'zz-runtime-model');

    expect(AiRun::query()->sole())
        ->provider->toBe('mistral')
        ->model->toBe('zz-runtime-model');
});

it('takes the person from the noerd guard, whatever the default guard of the application is', function (): void {
    config(['auth.defaults.guard' => 'web']);

    AiRunLoggerService::track('ZzAgent', fn() => null);

    expect(AiRun::query()->sole())
        ->tenant_id->toBe($this->user->selected_tenant_id)
        ->noerd_user_id->toBe($this->user->id);
});

it('logs a run for an explicit tenant without a signed-in person', function (): void {
    auth()->logout();

    AiRunLoggerService::track('ZzAgent', fn(): TextResponse => zzTextResponse(), tenantId: $this->user->selected_tenant_id);

    expect(AiRun::query()->acrossTenants()->sole())
        ->tenant_id->toBe($this->user->selected_tenant_id)
        ->noerd_user_id->toBeNull()
        ->status->toBe(AiRunStatus::Completed);
});

it('prefers the explicit tenant and person over the signed-in ones', function (): void {
    $tenant = NoerdTenant::factory()->create();
    $user = NoerdUser::factory()->create();

    AiRunLoggerService::track('ZzAgent', fn() => null, tenantId: $tenant->id, userId: $user->id);

    expect(AiRun::query()->acrossTenants()->sole())
        ->tenant_id->toBe($tenant->id)
        ->noerd_user_id->toBe($user->id);
});

it('refuses a call without a tenant', function (): void {
    auth()->logout();

    expect(fn() => AiRunLoggerService::track('ZzAgent', fn() => null))->toThrow(RuntimeException::class, 'requires a tenant')
        ->and(AiRun::query()->acrossTenants()->count())->toBe(0);
});
