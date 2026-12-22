<?php

declare(strict_types=1);

namespace Noerd\Agents\Resources;

use Illuminate\Database\Eloquent\Model;
use Noerd\Agents\Models\AiToolCall;
use Noerd\Resources\Resource;

class AiToolCallResource extends Resource
{
    public static function model(): string
    {
        return AiToolCall::class;
    }

    public static function contract(): array
    {
        return [
            'label' => 'tool call',
            'operations' => ['list', 'get'],
        ];
    }

    public function eagerLoads(): array
    {
        return ['user'];
    }

    public function currentValue(Model $record, string $field): mixed
    {
        /** @var AiToolCall $record */
        return match ($field) {
            'user_name' => $record->user?->name,
            'arguments_json' => $record->arguments === null
                ? null
                : (string) json_encode($record->arguments, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            default => parent::currentValue($record, $field),
        };
    }
}
