<?php

declare(strict_types=1);

namespace Noerd\Agents\Actions;

use Noerd\Agents\Confirmations\AiConfirmationReviewService;
use Noerd\Agents\Models\AiConfirmation;
use Noerd\Agents\Resources\AiConfirmationResource;
use Noerd\Resources\Action;

final class RejectAiConfirmation extends Action
{
    protected string $resource = AiConfirmationResource::class;

    protected bool $destructive = true;

    protected bool|string $confirm = 'Reject this proposal?';

    public function __construct(private readonly AiConfirmationReviewService $aiConfirmationReviewService) {}

    public function description(): string
    {
        return 'Rejects an open AI proposal: nothing is applied. A proposal decided already is refused.';
    }

    public function handle(AiConfirmation $confirmation): void
    {
        $this->aiConfirmationReviewService->reject($confirmation);
        $this->answer(__('Rejected'));
    }
}
