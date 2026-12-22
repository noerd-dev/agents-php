<?php

declare(strict_types=1);

namespace Noerd\Agents\Tests;

use Laravel\Ai\AiServiceProvider;
use Laravel\Mcp\Server\McpServiceProvider;
use Laravel\Passport\PassportServiceProvider;
use Noerd\Agents\Providers\NoerdAgentsServiceProvider;
use Noerd\Mcp\Providers\NoerdMcpServiceProvider;
use Noerd\Testing\ModuleTestCase;

abstract class TestCase extends ModuleTestCase
{
    protected array $moduleProviders = [NoerdMcpServiceProvider::class, NoerdAgentsServiceProvider::class];

    protected function getPackageProviders($app): array
    {
        return [AiServiceProvider::class, McpServiceProvider::class, PassportServiceProvider::class, ...parent::getPackageProviders($app)];
    }
}
