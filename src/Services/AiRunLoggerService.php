<?php

declare(strict_types=1);

namespace Noerd\Agents\Services;

use Closure;
use Laravel\Ai\Attributes\Model as ModelAttribute;
use Laravel\Ai\Attributes\Provider as ProviderAttribute;
use Laravel\Ai\Enums\Lab;
use Laravel\Ai\Events\InvokingTool;
use Laravel\Ai\Events\StartingStep;
use Laravel\Ai\Events\StepCompleted;
use Laravel\Ai\Events\StepFailed;
use Laravel\Ai\Events\ToolFailed;
use Laravel\Ai\Events\ToolInvoked;
use Laravel\Ai\Responses\EmbeddingsResponse;
use Laravel\Ai\Responses\StreamableAgentResponse;
use Laravel\Ai\Responses\StreamedAgentResponse;
use Laravel\Ai\Responses\TextResponse;
use Noerd\Agents\Enums\AiRunStatus;
use Noerd\Agents\Exceptions\AiBudgetExceededException;
use Noerd\Agents\Helpers\AiPricing;
use Noerd\Agents\Models\AiRun;
use Noerd\Agents\Models\AiUsage;
use Noerd\Helpers\NoerdAuth;
use Noerd\Helpers\TenantHelper;
use Noerd\Services\TenantContextService;
use ReflectionClass;
use RuntimeException;
use Throwable;

class AiRunLoggerService
{
    private static ?int $currentRunId = null;

    private static ?int $currentTenantId = null;

    /** @var array<int, true> */
    private static array $stepRuns = [];

    /** @var array<string, array{run: int, tenant: int, outer?: array{int|null, int|null}}> */
    private static array $streams = [];

    public static function currentRunId(): ?int
    {
        return self::$currentRunId;
    }

    /**
     * Run an agent call and record it as an AiRun with its token usage.
     *
     * A used-up monthly budget throws before anything is logged or sent. A stream stays running until it was read.
     *
     * @throws AiBudgetExceededException
     */
    public static function track(
        string $agentClass,
        Closure $callback,
        ?int $tenantId = null,
        ?int $userId = null,
        ?string $provider = null,
        ?string $model = null,
    ): mixed {
        // A command or a job has no noerd guard: its tenant context answers.
        $tenantId ??= TenantHelper::currentTenantId();

        if (! $tenantId) {
            throw new RuntimeException(
                'AiRunLoggerService::track() requires a tenant: pass tenantId or call it as an authenticated user with a selected tenant.',
            );
        }

        AiBudgetService::ensureAvailable($tenantId);

        $run = TenantContextService::run($tenantId, fn(): AiRun => AiRun::create([
            'noerd_user_id' => $userId ?? NoerdAuth::id() ?? app(AgentSettingsService::class)->userIdFor($tenantId, AgentRegistryService::keyOf($agentClass)),
            'agent' => class_basename($agentClass),
            'status' => AiRunStatus::Running,
            'provider' => $provider ?? self::providerOf($agentClass) ?? config('ai.default'),
            'model' => $model ?? self::modelOf($agentClass),
            'started_at' => now(),
        ]));

        $previousRunId = self::$currentRunId;
        $previousTenantId = self::$currentTenantId;
        self::$currentRunId = (int) $run->getKey();
        self::$currentTenantId = (int) $tenantId;

        try {
            $response = $callback();
        } catch (Throwable $e) {
            self::finish($run, AiRunStatus::Failed);

            throw $e;
        } finally {
            self::$currentRunId = $previousRunId;
            self::$currentTenantId = $previousTenantId;
        }

        if ($response instanceof StreamableAgentResponse) {
            return self::followStream($run, $response, (int) $tenantId);
        }

        self::finish($run, AiRunStatus::Completed, $response);

        return $response;
    }

    public static function recordStep(StepCompleted|StepFailed $event): void
    {
        $usage = $event instanceof StepCompleted ? $event->response->usage : $event->usage;
        $running = self::runOf($event->invocationId);

        if ($running === null || $usage === null) {
            return;
        }

        $provider = $event instanceof StepCompleted ? ($event->response->meta->provider ?? $event->provider->name()) : $event->provider->name();
        $model = $event instanceof StepCompleted ? ($event->response->meta->model ?? $event->model) : $event->model;
        $tokens = AiPricing::charge($provider, $model, $usage->inputTokens, $usage->outputTokens);
        $fees = $event instanceof StepCompleted ? AiPricing::toolFees($provider, $event->response->providerToolCalls) : 0.0;

        AiUsage::create([
            'ai_run_id' => $running['run'],
            'prompt_tokens' => $usage->inputTokens,
            'completion_tokens' => $usage->outputTokens,
            'total_tokens' => $usage->totalTokens(),
            'cost_usd' => $tokens === null && $fees === 0.0 ? null : (float) $tokens + $fees,
        ]);

        self::$stepRuns[$running['run']] = true;

        if ($event instanceof StepCompleted) {
            TenantContextService::run($running['tenant'], fn() => AiRun::query()->whereKey($running['run'])->update(['provider' => $provider, 'model' => $model]));
        }
    }

    /**
     * @throws AiBudgetExceededException
     */
    public static function ensureBudgetForStep(StartingStep $event): void
    {
        $running = self::runOf($event->invocationId);

        if ($running !== null && isset(self::$stepRuns[$running['run']])) {
            AiBudgetService::ensureAvailable($running['tenant']);
        }
    }

    /**
     * A stream runs its tools after track() returned, so its run is the current one while a tool works.
     */
    public static function enterTool(InvokingTool $event): void
    {
        $stream = self::$streams[$event->invocationId] ?? null;

        if ($stream !== null && self::$currentRunId !== $stream['run']) {
            self::$streams[$event->invocationId]['outer'] = [self::$currentRunId, self::$currentTenantId];
            self::$currentRunId = $stream['run'];
            self::$currentTenantId = $stream['tenant'];
        }
    }

    public static function leaveTool(ToolInvoked|ToolFailed $event): void
    {
        if (isset(self::$streams[$event->invocationId]['outer'])) {
            [self::$currentRunId, self::$currentTenantId] = self::$streams[$event->invocationId]['outer'];
        }
    }

    /**
     * @return array{run: int, tenant: int}|null
     */
    private static function runOf(string $invocationId): ?array
    {
        return self::$streams[$invocationId]
            ?? (self::$currentRunId === null || self::$currentTenantId === null ? null : ['run' => self::$currentRunId, 'tenant' => self::$currentTenantId]);
    }

    private static function followStream(AiRun $run, StreamableAgentResponse $stream, int $tenantId): StreamableAgentResponse
    {
        self::$streams[$stream->invocationId] = ['run' => (int) $run->getKey(), 'tenant' => $tenantId];

        $end = function (AiRunStatus $status, ?StreamedAgentResponse $response = null) use ($run, $stream): void {
            unset(self::$streams[$stream->invocationId]);
            self::finish($run, $status, $response);
        };

        return $stream
            ->then(fn(StreamedAgentResponse $response) => $end(AiRunStatus::Completed, $response))
            ->catch(fn(Throwable $failure) => $end(AiRunStatus::Failed));
    }

    private static function finish(AiRun $run, AiRunStatus $status, mixed $response = null): void
    {
        if (! isset(self::$stepRuns[(int) $run->getKey()])) {
            self::recordResponse($run, $response);
        }

        unset(self::$stepRuns[(int) $run->getKey()]);

        $run->update([
            'status' => $status,
            'finished_at' => now(),
        ]);
    }

    /**
     * Of a failover list the first provider, the one laravel/ai tries first.
     */
    private static function providerOf(string $agentClass): ?string
    {
        $value = self::attributeValue($agentClass, ProviderAttribute::class);

        if (is_array($value)) {
            $first = array_key_first($value);
            $value = is_string($first) ? $first : ($value[$first] ?? null);
        }

        return match (true) {
            $value instanceof Lab => $value->value,
            is_string($value) && $value !== '' => $value,
            default => null,
        };
    }

    private static function modelOf(string $agentClass): ?string
    {
        $value = self::attributeValue($agentClass, ModelAttribute::class);

        return is_string($value) && $value !== '' ? $value : null;
    }

    /**
     * @param  class-string  $attributeClass
     */
    private static function attributeValue(string $agentClass, string $attributeClass): mixed
    {
        if (! class_exists($agentClass)) {
            return null;
        }

        $attributes = (new ReflectionClass($agentClass))->getAttributes($attributeClass);

        return $attributes === [] ? null : $attributes[0]->newInstance()->value;
    }

    private static function recordResponse(AiRun $run, mixed $response): void
    {
        if (! $response instanceof TextResponse && ! $response instanceof EmbeddingsResponse) {
            return;
        }

        $provider = $response->meta->provider ?? $run->provider;
        $model = $response->meta->model ?? $run->model;

        AiUsage::create([
            'ai_run_id' => $run->id,
            'prompt_tokens' => $response->usage->inputTokens,
            'completion_tokens' => $response->usage->outputTokens,
            'total_tokens' => $response->usage->totalTokens(),
            'cost_usd' => AiPricing::charge(
                provider: $provider,
                model: $model,
                promptTokens: $response->usage->inputTokens,
                completionTokens: $response->usage->outputTokens,
            ),
        ]);

        $run->update([
            'provider' => $provider,
            'model' => $model,
        ]);
    }
}
