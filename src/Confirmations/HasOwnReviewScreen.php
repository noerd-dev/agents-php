<?php

declare(strict_types=1);

namespace Noerd\Agents\Confirmations;

use Noerd\Agents\Data\ModalTarget;
use Noerd\Agents\Models\AiConfirmation;

/**
 * A handler whose open proposals are reviewed on a screen of the owning module instead of the generic review.
 */
interface HasOwnReviewScreen
{
    public function reviewTarget(AiConfirmation $confirmation): ModalTarget;
}
