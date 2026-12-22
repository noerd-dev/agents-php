<?php

declare(strict_types=1);

namespace Noerd\Agents\Tests\Fixtures;

use Illuminate\Validation\ValidationException;
use Noerd\Agents\Confirmations\HasReviewFormActions;
use Noerd\Agents\Models\AiConfirmation;

/**
 * The run handler that runs a button of the review form's YAML.
 */
class ZzFormActionHandler extends ZzRunHandler implements HasReviewFormActions
{
    public static function type(): string
    {
        return 'zz_form_action';
    }

    public function reviewFormActions(): array
    {
        return ['zzFillNote' => ['label' => 'Zz Fill'], 'zzRefuse' => ['label' => 'Zz Refuse']];
    }

    public function runReviewFormAction(string $action, array $formValues, AiConfirmation $confirmation): array
    {
        if ($action === 'zzRefuse') {
            throw ValidationException::withMessages(['provider' => 'Zz refused.']);
        }

        $formValues['note'] = 'Filled for ' . (string) ($formValues['provider'] ?? '');

        return $formValues;
    }
}
