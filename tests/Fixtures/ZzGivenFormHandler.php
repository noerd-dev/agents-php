<?php

declare(strict_types=1);

namespace Noerd\Agents\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;
use Noerd\Agents\Data\ReviewForm;
use Noerd\Agents\Models\AiConfirmation;
use Throwable;

/**
 * The run handler with the review form a test hands it.
 */
class ZzGivenFormHandler extends ZzRunHandler
{
    public function __construct(
        private readonly ?ReviewForm $form = null,
        private readonly ?Throwable $failure = null,
    ) {}

    public static function type(): string
    {
        return 'zz_given_form';
    }

    public function apply(AiConfirmation $confirmation): ?Model
    {
        throw_if($this->failure !== null, $this->failure);

        return null;
    }

    public function reviewForm(AiConfirmation $confirmation): ?ReviewForm
    {
        return $this->form;
    }
}
