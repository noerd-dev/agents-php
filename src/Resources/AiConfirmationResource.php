<?php

declare(strict_types=1);

namespace Noerd\Agents\Resources;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Noerd\Agents\Confirmations\AiConfirmationRegistryService;
use Noerd\Agents\Confirmations\AiConfirmationReviewService;
use Noerd\Agents\Confirmations\AiConfirmationService;
use Noerd\Agents\Data\ModalTarget;
use Noerd\Agents\Models\AiConfirmation;
use Noerd\Resources\Resource;

/**
 * The proposals of AI agents; never written as a record, only decided.
 */
class AiConfirmationResource extends Resource
{
    public const string ALL_STATUSES = 'all';

    public static function model(): string
    {
        return AiConfirmation::class;
    }

    public static function contract(): array
    {
        return [
            'label' => 'AI confirmation',
            'operations' => ['list', 'get'],
            'fields' => [
                'created_at' => ['type' => 'datetime', 'sortable' => true],
                'type' => ['type' => 'string'],
                'type_label' => ['type' => 'string'],
                'scope' => ['type' => 'string', 'filterable' => true],
                'summary' => ['type' => 'string', 'nullable' => true],
                'proposal' => ['type' => 'string'],
                'source_label' => ['type' => 'string'],
                'status' => [
                    'type' => 'enum',
                    'values' => ['pending', 'approved', 'rejected'],
                    'sortable' => true,
                ],
                'decision' => ['type' => 'string'],
                'error' => ['type' => 'string', 'nullable' => true],
                'details' => ['type' => 'map', 'nullable' => true],
                'record' => ['type' => 'map', 'nullable' => true],
                'review_url' => ['type' => 'string'],
                'depends_on_id' => ['type' => 'integer', 'nullable' => true, 'sortable' => true],
            ],
            'filters' => [
                'confirmation_status' => ['type' => 'string', 'nullable' => true],
            ],
        ];
    }

    public function newQuery(): Builder
    {
        return app(AiConfirmationService::class)->visible(parent::newQuery());
    }

    public function applyFilters(Builder $query, array $filters): void
    {
        $status = $filters['confirmation_status'] ?? null;
        unset($filters['confirmation_status']);

        parent::applyFilters($query, $filters);

        if (is_string($status) && $status !== '' && $status !== self::ALL_STATUSES) {
            $query->where($query->getModel()->qualifyColumn('status'), $status);
        }
    }

    /**
     * A proposal and the one waiting for it are often written in the same second, so the id breaks the tie.
     */
    public function order(Builder $query, ?string $sort = null, string $direction = 'asc'): void
    {
        $model = $query->getModel();

        if ($sort !== null && $sort !== 'depends_on_id' && in_array($sort, $this->sortColumns(), true)) {
            $query->orderBy($model->qualifyColumn($sort), $direction === 'desc' ? 'desc' : 'asc');
        } else {
            $query->orderBy($model->qualifyColumn('depends_on_id'), $direction === 'desc' ? 'desc' : 'asc');
        }

        $query->orderByDesc($model->qualifyColumn('created_at'))->orderByDesc($model->getQualifiedKeyName());
    }

    public function currentValue(Model $record, string $field): mixed
    {
        /** @var AiConfirmation $record */
        $aiConfirmationRegistryService = app(AiConfirmationRegistryService::class);
        $handler = $aiConfirmationRegistryService->has($record->type) ? $aiConfirmationRegistryService->handlerFor($record->type) : null;

        return match ($field) {
            'type_label' => $handler?->label() ?? $record->type,
            'proposal' => $handler?->summarize($record->payload ?? [], $record->subjectRecord()) ?? (string) $record->summary,
            'source_label' => $handler?->subjectLabel($record->subjectRecord()) ?? '',
            'status' => $record->status->value,
            'decision' => $record->status->value . ($record->wasAppliedAutomatically() ? '_auto' : ''),
            'details' => app(AiConfirmationReviewService::class)->facts($record) ?: null,
            'record' => app(AiConfirmationReviewService::class)->formValues($record),
            'review_url' => app(AiConfirmationService::class)->reviewTargetFor($record)->url() ?? ModalTarget::review((int) $record->getKey())->url(),
            default => parent::currentValue($record, $field),
        };
    }
}
