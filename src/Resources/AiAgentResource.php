<?php

declare(strict_types=1);

namespace Noerd\Agents\Resources;

use Illuminate\Database\Eloquent\Model;
use Noerd\Agents\Models\AiAgentSetting;
use Noerd\Agents\Services\AgentRegistryService;
use Noerd\Agents\Services\AgentSettingsService;
use Noerd\Agents\Services\AgentToolsService;
use Noerd\Resources\ModelResource;

class AiAgentResource extends ModelResource
{
    protected string|false|null $listYaml = 'noerd-agents::ai-agents-list';

    protected string|false|null $detailYaml = 'noerd-agents::ai-agent-detail';

    public static function model(): string
    {
        return AiAgentSetting::class;
    }

    public static function contract(): array
    {
        return [
            'label' => 'AI agent',
            'createOnly' => ['agent'],
        ];
    }

    public function eagerLoads(): array
    {
        return ['user'];
    }

    public function currentValue(Model $record, string $field): mixed
    {
        /** @var AiAgentSetting $record */
        return match ($field) {
            'agent_label' => app(AgentRegistryService::class)->labelOf((string) $record->agent) ?? (string) $record->agent,
            'user_name' => $record->user?->name,
            'tools' => implode("\n", app(AgentToolsService::class)->overview((string) $record->agent, (int) $record->tenant_id)),
            default => parent::currentValue($record, $field),
        };
    }

    public function performCreate(array $data): Model
    {
        return app(AgentSettingsService::class)->save($data);
    }

    public function performUpdate(Model $record, array $data): Model
    {
        /** @var AiAgentSetting $record */
        return app(AgentSettingsService::class)->save($data, $record);
    }
}
