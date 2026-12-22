<?php

declare(strict_types=1);

namespace Noerd\Agents\Confirmations;

use Illuminate\Validation\ValidationException;
use Noerd\Agents\Models\AiConfirmation;

/**
 * A handler with buttons of its own above the review form; they fill the form and store nothing.
 */
interface HasReviewFormActions
{
    /**
     * @return array<string, array{label: string, icon?: string}>  by the name runReviewFormAction() gets
     */
    public function reviewFormActions(): array;

    /**
     * @param  array<string, mixed>  $formValues
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public function runReviewFormAction(string $action, array $formValues, AiConfirmation $confirmation): array;
}
