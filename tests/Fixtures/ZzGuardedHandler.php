<?php

declare(strict_types=1);

namespace Noerd\Agents\Tests\Fixtures;

use Noerd\Agents\Confirmations\AuthorizesDecision;
use Noerd\Agents\Models\AiConfirmation;

/**
 * A handler that names who may decide its proposals itself.
 */
class ZzGuardedHandler extends ZzOtherScopeHandler implements AuthorizesDecision
{
    public function __construct(private readonly bool $allowed = true) {}

    public static function type(): string
    {
        return 'zz_guarded';
    }

    public function mayDecide(AiConfirmation $confirmation): bool
    {
        return $this->allowed;
    }
}
