<?php

declare(strict_types=1);

namespace Noerd\Agents\Enums;

enum AiRunStatus: string
{
    case Running = 'running';
    case Completed = 'completed';
    case Failed = 'failed';
}
