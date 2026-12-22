<?php

declare(strict_types=1);

namespace Noerd\Agents\CustomPages;

use Illuminate\Database\Eloquent\Model;
use Noerd\Agents\Confirmations\AiConfirmationReviewService;
use Noerd\Agents\Models\AiConfirmation;
use Noerd\Agents\Resources\AiConfirmationResource;
use Noerd\CustomPages\Attributes\Tool;
use Noerd\CustomPages\CustomPage;

/**
 * One proposal with the form of the record it would write; saving it approves.
 */
final class AiConfirmationReview extends CustomPage
{
    protected ?string $resource = AiConfirmationResource::class;

    public function __construct(private readonly AiConfirmationReviewService $aiConfirmationReviewService) {}

    /**
     * @param  AiConfirmation  $record
     */
    public function props(?Model $record, array $query = []): array
    {
        $tool = fn(string $name): string => route('noerd-agents.ai-confirmations.edit.tool', ['modelId' => $record->id, 'tool' => $name], absolute: false);

        return ['review' => $this->aiConfirmationReviewService->present($record, ['approve' => $tool('approve'), 'reject' => $tool('reject')])];
    }

    #[Tool('Approves the proposal with the reviewed values of its form.', message: 'Approved')]
    public function approve(AiConfirmation $confirmation, array $record = []): void
    {
        $this->aiConfirmationReviewService->approve($confirmation, $record);
    }

    #[Tool('Rejects the proposal: nothing is applied.', message: 'Rejected', destructive: true)]
    public function reject(AiConfirmation $confirmation): void
    {
        $this->aiConfirmationReviewService->reject($confirmation);
    }

    #[Tool('Runs a button of the form and answers the values it fills in. Nothing is saved.', readOnly: true)]
    public function fill(AiConfirmation $confirmation, string $action, array $values = []): array
    {
        return $this->aiConfirmationReviewService->runFormAction($confirmation, $action, $values);
    }
}
