<?php

declare(strict_types=1);

namespace Noerd\Agents\Confirmations;

use Illuminate\Database\Eloquent\Model;
use Noerd\Agents\Data\ModalTarget;
use Noerd\Agents\Data\ReviewForm;
use Noerd\Agents\Models\AiConfirmation;

/**
 * One kind of action an AI agent may propose, registered on the AiConfirmationRegistryService.
 */
interface AiConfirmationHandler
{
    /**
     * Stored in noerd_ai_confirmations.type and the key of the tenant's review setting.
     */
    public static function type(): string;

    public static function scope(): string;

    /**
     * The models a proposal shows records of: who may read all of them sees it, also without deciding it.
     *
     * @return list<class-string<Model>>
     */
    public static function shownModels(): array;

    public function label(): string;

    /**
     * @param  array<string, mixed>  $payload
     */
    public function summarize(array $payload, ?Model $subject): string;

    /**
     * @return array<string, string>
     */
    public function describe(AiConfirmation $confirmation): array;

    public function apply(AiConfirmation $confirmation): ?Model;

    public function subjectLabel(?Model $subject): ?string;

    public function subjectTarget(AiConfirmation $confirmation): ?ModalTarget;

    public function resultTarget(AiConfirmation $confirmation): ?ModalTarget;

    /**
     * Null when the proposal has no form: the screen then shows describe() with a plain Approve button.
     */
    public function reviewForm(AiConfirmation $confirmation): ?ReviewForm;

    /**
     * Undo the formatting of reviewForm(): "1.234,56" must come back as 1234.56, not 1.0.
     *
     * @param  array<string, mixed>  $formValues
     * @return array<string, mixed>
     */
    public function reviewedValues(array $formValues): array;

    /**
     * The proposal to decide first; it is offered, never a block.
     */
    public function prerequisite(AiConfirmation $confirmation): ?AiConfirmation;
}
