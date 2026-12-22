<?php

declare(strict_types=1);

namespace Noerd\Agents\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use Noerd\Agents\Confirmations\AiConfirmationHandler;
use Noerd\Agents\Data\ModalTarget;
use Noerd\Agents\Data\ReviewDocument;
use Noerd\Agents\Data\ReviewForm;
use Noerd\Agents\Enums\AiRunStatus;
use Noerd\Agents\Models\AiConfirmation;
use Noerd\Agents\Models\AiRun;

/**
 * Applying the proposal records an AiRun for the `provider` of its payload.
 */
class ZzRunHandler implements AiConfirmationHandler
{
    public static function type(): string
    {
        return 'zz_record_run';
    }

    public static function scope(): string
    {
        return 'zz';
    }

    public static function shownModels(): array
    {
        return [AiRun::class];
    }

    public function label(): string
    {
        return 'Record run';
    }

    public function summarize(array $payload, ?Model $subject): string
    {
        return 'Record run for ' . (string) ($payload['provider'] ?? '');
    }

    public function describe(AiConfirmation $confirmation): array
    {
        return array_filter([
            'Provider' => (string) ($confirmation->payload['provider'] ?? ''),
            'Source' => $this->subjectLabel($confirmation->subject) ?? '',
        ], fn(string $value): bool => $value !== '');
    }

    public function apply(AiConfirmation $confirmation): ?Model
    {
        $provider = mb_trim((string) ($confirmation->payload['provider'] ?? ''));

        if ($provider === '') {
            throw new InvalidArgumentException('The run proposal carries no provider.');
        }

        return AiRun::create([
            'tenant_id' => $confirmation->tenant_id,
            'noerd_user_id' => $confirmation->decided_by,
            'status' => AiRunStatus::Completed,
            'provider' => $provider,
            'started_at' => now(),
            'finished_at' => now(),
        ]);
    }

    public function subjectLabel(?Model $subject): ?string
    {
        return $subject instanceof AiRun ? 'Run #' . $subject->id : null;
    }

    public function subjectTarget(AiConfirmation $confirmation): ?ModalTarget
    {
        return $confirmation->subject_id
            ? new ModalTarget(route: 'zz.run.detail', arguments: ['modelId' => $confirmation->subject_id], label: 'Open run')
            : null;
    }

    public function resultTarget(AiConfirmation $confirmation): ?ModalTarget
    {
        return $confirmation->result_id
            ? new ModalTarget(route: 'zz.run.detail', arguments: ['modelId' => $confirmation->result_id])
            : null;
    }

    public function reviewForm(AiConfirmation $confirmation): ?ReviewForm
    {
        return new ReviewForm(
            yaml: 'zz-agents::zz-run-review',
            modelClass: AiRun::class,
            values: ['provider' => (string) ($confirmation->payload['provider'] ?? '')],
            info: ['Zz Origin' => 'Runs cannot be edited here.'],
            documents: isset($confirmation->payload['document_url'])
                ? [new ReviewDocument(url: (string) $confirmation->payload['document_url'], name: 'zz-scan.pdf', kind: ReviewDocument::KIND_PDF, thumbnailUrl: 'https://example.test/zz-scan.jpg')]
                : [],
        );
    }

    public function reviewedValues(array $formValues): array
    {
        return $formValues;
    }

    public function prerequisite(AiConfirmation $confirmation): ?AiConfirmation
    {
        return null;
    }
}
