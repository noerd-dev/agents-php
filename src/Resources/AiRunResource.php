<?php

declare(strict_types=1);

namespace Noerd\Agents\Resources;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Noerd\Agents\Models\AiRun;
use Noerd\Resources\Resource;

class AiRunResource extends Resource
{
    public static function model(): string
    {
        return AiRun::class;
    }

    public static function contract(): array
    {
        return [
            'label' => 'AI run',
            'operations' => ['list', 'get'],
            'fields' => [
                'agent' => ['type' => 'string', 'nullable' => true, 'sortable' => true, 'filterable' => true],
                'status' => [
                    'type' => 'enum',
                    'values' => ['running', 'completed', 'failed'],
                    'sortable' => true,
                    'filterable' => true,
                ],
                'provider' => ['type' => 'string', 'nullable' => true, 'sortable' => true],
                'model' => ['type' => 'string', 'nullable' => true, 'sortable' => true],
                'started_at' => ['type' => 'datetime', 'nullable' => true, 'sortable' => true, 'filterable' => true],
                'finished_at' => ['type' => 'datetime', 'nullable' => true, 'sortable' => true],
                'user_name' => ['type' => 'string', 'nullable' => true],
                'total_tokens' => ['type' => 'integer'],
                'cost_usd' => ['type' => 'number', 'nullable' => true],
            ],
            'filters' => [
                'started_from' => ['type' => 'date', 'nullable' => true],
                'started_until' => ['type' => 'date', 'nullable' => true],
            ],
        ];
    }

    public function eagerLoads(): array
    {
        return [
            'user',
            'usages',
        ];
    }

    public function applyFilters(Builder $query, array $filters): void
    {
        $from = $filters['started_from'] ?? null;
        $until = $filters['started_until'] ?? null;
        unset($filters['started_from'], $filters['started_until']);

        parent::applyFilters($query, $filters);

        $column = $query->getModel()->qualifyColumn('started_at');

        if (is_string($from) && $from !== '') {
            $query->where($column, '>=', Carbon::parse($from)->startOfDay());
        }

        if (is_string($until) && $until !== '') {
            $query->where($column, '<=', Carbon::parse($until)->endOfDay());
        }
    }

    public function order(Builder $query, ?string $sort = null, string $direction = 'asc'): void
    {
        $model = $query->getModel();

        if ($sort !== null && in_array($sort, $this->sortColumns(), true)) {
            $query->orderBy($model->qualifyColumn($sort), $direction === 'desc' ? 'desc' : 'asc')
                ->orderByDesc($model->getQualifiedKeyName());

            return;
        }

        $query->latest($model->qualifyColumn('started_at'))->orderByDesc($model->getQualifiedKeyName());
    }

    public function currentValue(Model $record, string $field): mixed
    {
        /** @var AiRun $record */
        return match ($field) {
            'user_name' => $record->userName(),
            'total_tokens' => $record->totalTokens(),
            'cost_usd' => $record->costUsd(),
            'status' => $record->status?->value,
            default => parent::currentValue($record, $field),
        };
    }
}
