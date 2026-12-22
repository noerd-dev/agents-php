<?php

declare(strict_types=1);

namespace Noerd\Agents\Exceptions;

use RuntimeException;

class AiBudgetExceededException extends RuntimeException
{
    public function __construct(public readonly int $tenantId)
    {
        parent::__construct(__('The AI budget of this month is used up. It renews on the first of next month.'));
    }
}
