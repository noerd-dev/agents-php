<?php

declare(strict_types=1);

namespace Noerd\Agents\Tests\Fixtures;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;
use Noerd\Helpers\NoerdAuth;
use Noerd\Helpers\TenantHelper;
use Throwable;

/**
 * Answers as whom and in which tenant it runs, or throws.
 */
class ZzActorTool extends Tool
{
    protected string $name = 'zz_actor';

    public function __construct(private readonly ?Throwable $failure = null) {}

    public function description(): string
    {
        return $this->actor();
    }

    public function schema(JsonSchema $schema): array
    {
        return [$this->actor() => $schema->string()];
    }

    public function handle(): Response
    {
        throw_if($this->failure !== null, $this->failure);

        return Response::text($this->actor());
    }

    private function actor(): string
    {
        return NoerdAuth::user()?->name . ' in ' . TenantHelper::currentTenantId();
    }
}
