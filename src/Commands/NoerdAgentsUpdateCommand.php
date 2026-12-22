<?php

declare(strict_types=1);

namespace Noerd\Agents\Commands;

class NoerdAgentsUpdateCommand extends NoerdAgentsInstallCommand
{
    protected $signature = 'noerd:update-agents';

    protected $description = 'Update the Noerd Agents module';
}
