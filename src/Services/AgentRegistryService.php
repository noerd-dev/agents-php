<?php

declare(strict_types=1);

namespace Noerd\Agents\Services;

use InvalidArgumentException;
use Laravel\Ai\Contracts\Agent;

/**
 * The agents that work with records and the tools they may use; a registration only narrows, it never opens.
 */
final class AgentRegistryService
{
    /** @var array<string, array{class: class-string<Agent>, label: string, resources: array<string, list<string>|null>, settings: list<string>}> */
    private array $agents = [];

    public static function keyOf(string $agentClass): string
    {
        return class_basename($agentClass);
    }

    /**
     * @param  class-string<Agent>  $agentClass
     * @param  array<int|string, string|list<string>>  $resources
     * @param  list<string>  $settings
     */
    public function register(string $agentClass, string $label, array $resources = [], array $settings = []): void
    {
        $key = self::keyOf($agentClass);

        if (isset($this->agents[$key]) && $this->agents[$key]['class'] !== $agentClass) {
            throw new InvalidArgumentException("Two agents are named [{$key}]: {$this->agents[$key]['class']} and {$agentClass}.");
        }

        $tools = [];

        foreach ($resources as $type => $named) {
            is_int($type)
                ? $tools[(string) $named] = null
                : $tools[$type] = array_values((array) $named);
        }

        $this->agents[$key] = ['class' => $agentClass, 'label' => $label, 'resources' => $tools, 'settings' => array_values($settings)];
    }

    public function has(string $key): bool
    {
        return isset($this->agents[$key]);
    }

    /**
     * @return list<string>
     */
    public function resourcesOf(string $key): array
    {
        return array_keys($this->agents[$key]['resources'] ?? []);
    }

    /**
     * Null: every tool its screens open.
     *
     * @return list<string>|null
     */
    public function toolsOf(string $key, string $resource): ?array
    {
        return $this->agents[$key]['resources'][$resource] ?? null;
    }

    /**
     * @return list<string>
     */
    public function settingsOf(string $key): array
    {
        return $this->agents[$key]['settings'] ?? [];
    }

    public function labelOf(string $key): ?string
    {
        return isset($this->agents[$key]) ? __($this->agents[$key]['label']) : null;
    }

    /**
     * @return array<string, string>
     */
    public function options(): array
    {
        return array_map(fn(array $agent): string => __($agent['label']), $this->agents);
    }
}
