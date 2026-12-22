<?php

declare(strict_types=1);

namespace Noerd\Agents\Confirmations;

use Noerd\Agents\Models\AiConfirmation;

/**
 * A handler that names who may decide its proposals, when applying touches more than the review form's model.
 */
interface AuthorizesDecision
{
    public function mayDecide(AiConfirmation $confirmation): bool;
}
