<?php

declare(strict_types=1);

namespace Noerd\Agents\Providers;

use Closure;
use Illuminate\Support\Facades\Event;
use Laravel\Ai\Events\InvokingTool;
use Laravel\Ai\Events\StartingStep;
use Laravel\Ai\Events\StepCompleted;
use Laravel\Ai\Events\StepFailed;
use Laravel\Ai\Events\ToolFailed;
use Laravel\Ai\Events\ToolInvoked;
use Noerd\Agents\Commands\NoerdAgentsInstallCommand;
use Noerd\Agents\Commands\NoerdAgentsUpdateCommand;
use Noerd\Agents\Commands\PruneToolCallsCommand;
use Noerd\Agents\Commands\RecalculateAiCostsCommand;
use Noerd\Agents\Commands\SetAiLimitCommand;
use Noerd\Agents\Confirmations\AiConfirmationRegistryService;
use Noerd\Agents\Helpers\AnthropicWorkspace;
use Noerd\Agents\Resources\Extensions\AgentUserExtension;
use Noerd\Agents\Services\AgentRegistryService;
use Noerd\Agents\Services\AgentUserService;
use Noerd\Agents\Services\AiRunAgentsService;
use Noerd\Agents\Services\AiRunLoggerService;
use Noerd\Data\FieldTypeDefinition;
use Noerd\Helpers\FormatHelper;
use Noerd\Helpers\TenantHelper;
use Noerd\Mcp\Services\McpChannelCallsService;
use Noerd\Models\NoerdUser;
use Noerd\Providers\NoerdModuleServiceProvider;
use Noerd\Resources\ResourceContext;
use Noerd\Services\ChannelCatalogService;
use Noerd\Services\ListCellRendererRegistryService;
use Noerd\Services\SignInBlockerRegistryService;

class NoerdAgentsServiceProvider extends NoerdModuleServiceProvider
{
    protected string $moduleKey = 'noerd-agents';

    protected array $commands = [
        NoerdAgentsInstallCommand::class,
        NoerdAgentsUpdateCommand::class,
        PruneToolCallsCommand::class,
        RecalculateAiCostsCommand::class,
        SetAiLimitCommand::class,
    ];

    protected array $configs = ['noerd-agents'];

    protected function registerModule(): void
    {
        $this->app->singleton(AiConfirmationRegistryService::class, fn($app): AiConfirmationRegistryService => new AiConfirmationRegistryService($app));

        $this->app->singleton(AgentRegistryService::class);
        $this->app->scoped(AgentUserService::class);
    }

    /**
     * @return array<string, class-string>
     */
    protected function resourceExtensions(): array
    {
        return [
            'noerd_user' => AgentUserExtension::class,
        ];
    }

    /**
     * @return array<string, Closure>
     */
    protected function picklists(): array
    {
        return [
            'aiRunAgents' => fn(): array => app(AiRunAgentsService::class)->options(),
            'aiAgents' => fn(): array => app(AgentRegistryService::class)->options(),
            'aiAgentUsers' => fn(): array => app(AgentUserService::class)->membersOf(TenantHelper::requireTenantId()),
        ];
    }

    /**
     * @return array<string, FieldTypeDefinition>
     */
    protected function fieldTypes(): array
    {
        return [
            'aiCost' => FieldTypeDefinition::element('noerd::lookup', fn(array $field, array $record): array => [
                'value' => isset($record['cost_usd']) ? FormatHelper::decimal((float) $record['cost_usd'], 4) . ' USD' : null,
            ]),
        ];
    }

    protected function bootModule(): void
    {
        $this->app->make(ListCellRendererRegistryService::class)->register('aiCost', 'noerd-agents::ai-cost');

        AnthropicWorkspace::applyHeader(config('noerd-agents.anthropic.workspace_id'));

        $this->app->make(SignInBlockerRegistryService::class)->register(
            'noerd-agents.agent_users',
            fn(NoerdUser $user): ?string => app(AgentUserService::class)->isAgent($user)
                ? __('This account belongs to an AI agent and cannot sign in.')
                : null,
        );

        Event::listen(StartingStep::class, AiRunLoggerService::ensureBudgetForStep(...));
        Event::listen(InvokingTool::class, AiRunLoggerService::enterTool(...));
        Event::listen([ToolInvoked::class, ToolFailed::class], AiRunLoggerService::leaveTool(...));
        Event::listen([StepCompleted::class, StepFailed::class], AiRunLoggerService::recordStep(...));

        $channelCatalogService = $this->app->make(ChannelCatalogService::class);
        $channelCatalogService->name(ResourceContext::AGENT, McpChannelCallsService::toolName(...));
        $channelCatalogService->extend(ResourceContext::AGENT, fn(?NoerdUser $user, ?int $tenantId): array => app(McpChannelCallsService::class)->agentSettingsCalls($user, $tenantId));
    }
}
