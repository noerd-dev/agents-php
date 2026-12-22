<?php

declare(strict_types=1);

namespace Noerd\Agents\Resources\Extensions;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Noerd\Agents\Models\AgentUser;
use Noerd\Agents\Services\AgentUserService;
use Noerd\Models\NoerdUser;
use Noerd\Resources\Field;
use Noerd\Resources\ResourceExtension;

/**
 * `is_agent` on Setup → Users, set only on create: a person's account never becomes an agent's.
 */
class AgentUserExtension extends ResourceExtension
{
    public function fields(): array
    {
        return [
            Field::boolean('is_agent')->nullable()->createOnly()->description('The account belongs to an AI agent: it acts for an agent and never signs in itself.'),
        ];
    }

    public function query(Builder $query): void
    {
        $table = $query->getModel()->getTable();

        if ($query->getQuery()->columns === null) {
            $query->select("{$table}.*");
        }

        $query->selectSub(
            AgentUser::query()->selectRaw('1')->whereColumn('noerd_ai_agent_users.noerd_user_id', "{$table}.id")->limit(1),
            'ai_is_agent',
        );
    }

    public function values(Model $record): array
    {
        return [
            'is_agent' => $record->getAttribute('ai_is_agent') !== null
                ? (bool) $record->getAttribute('ai_is_agent')
                : ($record instanceof NoerdUser && app(AgentUserService::class)->isAgent($record)),
        ];
    }

    public function saved(Model $record, array $data): void
    {
        if ($record instanceof NoerdUser && filter_var($data['is_agent'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            app(AgentUserService::class)->mark($record);
        }
    }
}
