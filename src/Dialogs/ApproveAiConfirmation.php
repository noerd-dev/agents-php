<?php

declare(strict_types=1);

namespace Noerd\Agents\Dialogs;

use Noerd\Agents\Confirmations\AiConfirmationReviewService;
use Noerd\Agents\Models\AiConfirmation;
use Noerd\Agents\Resources\AiConfirmationResource;
use Noerd\Resources\Dialog;

final class ApproveAiConfirmation extends Dialog
{
    protected string $resource = AiConfirmationResource::class;

    protected bool|string $confirm = 'Apply this proposal?';

    public function __construct(private readonly AiConfirmationReviewService $aiConfirmationReviewService) {}

    public function description(): string
    {
        return 'Approves an open AI proposal, so the handler of its type applies it. Read it with get_ai_confirmation first: `record` there holds the values that would be written, `details` the facts behind them. `record` here carries only the values to correct, by the same names. A proposal decided already is refused.';
    }

    public function handle(AiConfirmation $confirmation, array $data): void
    {
        $this->aiConfirmationReviewService->approve($confirmation, is_array($data['record'] ?? null) ? $data['record'] : []);
        $this->answer(__('Approved'));
    }
}
