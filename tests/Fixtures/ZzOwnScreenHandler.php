<?php

declare(strict_types=1);

namespace Noerd\Agents\Tests\Fixtures;

use Noerd\Agents\Confirmations\HasOwnReviewScreen;
use Noerd\Agents\Data\ModalTarget;
use Noerd\Agents\Models\AiConfirmation;

/**
 * The run handler with a review screen of its own module.
 */
class ZzOwnScreenHandler extends ZzRunHandler implements HasOwnReviewScreen
{
    public static function type(): string
    {
        return 'zz_own_screen';
    }

    public function reviewTarget(AiConfirmation $confirmation): ModalTarget
    {
        return new ModalTarget(route: 'zz.run-review', arguments: ['modelId' => $confirmation->id]);
    }
}
