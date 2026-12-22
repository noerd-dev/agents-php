<?php

declare(strict_types=1);

namespace Noerd\Agents\Tools;

use Closure;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Tools\McpServerTool;
use Laravel\Ai\Tools\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Noerd\Agents\Helpers\FailureMessage;
use Noerd\Agents\Models\AiToolCall;
use Noerd\Agents\Services\AgentActingService;
use Noerd\Agents\Services\AiRunLoggerService;
use Noerd\Helpers\SecretNames;
use Noerd\Models\NoerdUser;
use Throwable;

/**
 * A record tool on the `agent` channel, run as the agent user and logged as an AiToolCall of the running run.
 */
final class ActingTool extends McpServerTool
{
    private bool $failed = false;

    /**
     * @param  list<string>  $secretFields
     */
    public function __construct(
        object $tool,
        private readonly NoerdUser $user,
        private readonly int $tenantId,
        private readonly string $agent,
        private readonly array $secretFields = [],
    ) {
        parent::__construct($tool);
    }

    public function description(): string
    {
        return $this->acting(fn(): string => parent::description());
    }

    public function schema(JsonSchema $schema): array
    {
        return $this->acting(fn(): array => parent::schema($schema));
    }

    public function handle(Request $request): string
    {
        return $this->acting(function () use ($request): string {
            $this->failed = false;

            try {
                $answer = parent::handle($request);
            } catch (Throwable $exception) {
                $this->log($request, AiToolCall::STATUS_ERROR, FailureMessage::of($exception) ?? class_basename($exception));

                throw $exception;
            }

            $this->log($request, $this->failed ? AiToolCall::STATUS_ERROR : AiToolCall::STATUS_OK, $this->failed ? $answer : null);

            return $answer;
        });
    }

    protected function convertResponse(mixed $response): string
    {
        $this->failed = match (true) {
            $response instanceof Response => $response->isError(),
            $response instanceof ResponseFactory => (bool) $response->responses()->last()?->isError(),
            default => false,
        };

        return parent::convertResponse($response);
    }

    /**
     * @template TResult
     *
     * @param  Closure(): TResult  $work
     * @return TResult
     */
    private function acting(Closure $work): mixed
    {
        return app(AgentActingService::class)->run($this->user, $this->tenantId, $work);
    }

    private function log(Request $request, string $status, ?string $message): void
    {
        try {
            AiToolCall::query()->create([
                'tenant_id' => $this->tenantId,
                'ai_run_id' => AiRunLoggerService::currentRunId(),
                'noerd_user_id' => $this->user->getKey(),
                'agent' => $this->agent,
                'tool' => $this->name(),
                'arguments' => SecretNames::redact($request->toArray(), $this->secretFields),
                'status' => $status,
                'message' => $message === null ? null : mb_substr($message, 0, 2000),
            ]);
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
