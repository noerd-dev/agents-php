<?php

declare(strict_types=1);

namespace Noerd\Agents\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;
use Noerd\Agents\Confirmations\AiConfirmationHandler;
use Noerd\Agents\Confirmations\AiConfirmationService;
use Noerd\Agents\Data\ModalTarget;
use Noerd\Agents\Data\ReviewForm;
use Noerd\Agents\Models\AiConfirmation;
use Noerd\Agents\Models\AiRun;

/**
 * A handler of another scope, without a review form.
 */
class ZzOtherScopeHandler implements AiConfirmationHandler
{
    public static function type(): string
    {
        return 'zz_other';
    }

    public static function scope(): string
    {
        return 'zz2';
    }

    public static function shownModels(): array
    {
        return [AiRun::class];
    }

    public function label(): string
    {
        return 'Other action';
    }

    public function summarize(array $payload, ?Model $subject): string
    {
        return 'Other action ' . (string) ($payload['note'] ?? '');
    }

    public function describe(AiConfirmation $confirmation): array
    {
        return ['Note' => (string) ($confirmation->payload['note'] ?? '')];
    }

    public function apply(AiConfirmation $confirmation): ?Model
    {
        return null;
    }

    public function subjectLabel(?Model $subject): ?string
    {
        return null;
    }

    public function subjectTarget(AiConfirmation $confirmation): ?ModalTarget
    {
        return null;
    }

    public function resultTarget(AiConfirmation $confirmation): ?ModalTarget
    {
        return null;
    }

    public function reviewForm(AiConfirmation $confirmation): ?ReviewForm
    {
        return null;
    }

    public function reviewedValues(array $formValues): array
    {
        return $formValues;
    }

    /**
     * The open run proposal of the same subject.
     */
    public function prerequisite(AiConfirmation $confirmation): ?AiConfirmation
    {
        if (! $confirmation->subject) {
            return null;
        }

        return app(AiConfirmationService::class)
            ->pendingFor($confirmation->subject, ZzRunHandler::type())
            ->first();
    }
}
