<?php

declare(strict_types=1);

namespace Noerd\Agents\Commands;

use Illuminate\Console\Command;
use Noerd\Commands\Concerns\InstallsNoerdModule;

/**
 * Installs the module; it registers no tenant app, its screens are opened by the modules with handlers.
 */
class NoerdAgentsInstallCommand extends Command
{
    use InstallsNoerdModule;

    protected $signature = 'noerd:install-agents';

    protected $description = 'Install the Noerd Agents module';

    protected function getModuleName(): string
    {
        return 'Noerd Agents';
    }

    protected function getAppConfigsDir(): ?string
    {
        return $this->getModuleRoot() . '/app-configs/noerd-agents';
    }

    protected function ensureModuleSetup(): void
    {
        $this->ensureSetupNavigation('Administration', [
            'title' => 'AI Usage',
            'route' => 'noerd-agents.ai-runs.index',
            'icon' => 'chart-column',
        ]);

        $this->ensureSetupNavigation('Administration', [
            'title' => 'AI Budget',
            'route' => 'noerd-agents.ai-budget',
            'icon' => 'gauge',
        ]);

        $this->ensureSetupNavigation('Administration', [
            'title' => 'AI Agents',
            'route' => 'noerd-agents.ai-agents.index',
            'icon' => 'bot',
        ]);

        $this->ensureDetailFields('noerd-user-detail', [[
            'field' => 'is_agent',
            'label' => 'AI agent — the account acts for an agent and never signs in',
            'type' => 'checkbox',
            'span' => 12,
        ]]);

        $this->ensureListColumns('noerd-users-list', [[
            'field' => 'is_agent',
            'label' => 'AI agent',
            'type' => 'boolCheck',
            'width' => 0.4,
        ]]);
    }
}
