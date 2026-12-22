<?php

declare(strict_types=1);

namespace Noerd\Agents\Enums;

enum AiConfirmationStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';
}
