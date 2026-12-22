<?php

declare(strict_types=1);

namespace Noerd\Agents\Services;

use Laravel\Ai\Contracts\Tool;
use Noerd\Agents\Tools\ActingTool;
use Noerd\Helpers\LayoutFields;
use Noerd\Layout\FieldNames;
use Noerd\Mcp\Resources\ResourceTools;
use Noerd\Mcp\Settings\SettingsTools;
use Noerd\Models\NoerdUser;
use Noerd\Resources\Definition\DialogFields;
use Noerd\Resources\Definition\ResourceDirectory;
use Noerd\Resources\Dialog;
use Noerd\Resources\ResourceContext;
use Noerd\Resources\ResourceRegistry;
use Noerd\Settings\SettingsRegistry;

/**
 * The tools of an agent on the `agent` channel, acting as its agent user; without one it gets no tool.
 */
final class AgentToolsService
{
    public function __construct(
        private readonly AgentRegistryService $agentRegistryService,
        private readonly AgentSettingsService $agentSettingsService,
        private readonly AgentActingService $agentActingService,
        private readonly ResourceRegistry $registry,
        private readonly SettingsRegistry $settingsRegistry,
        private readonly ResourceDirectory $resourceDirectory,
    ) {}

    /**
     * @param  class-string  $agentClass
     * @return list<Tool>
     */
    public function for(string $agentClass, int $tenantId): array
    {
        $key = AgentRegistryService::keyOf($agentClass);
        $user = $this->agentSettingsService->userFor($tenantId, $key);

        if ($user === null || ! $this->agentRegistryService->has($key)) {
            return [];
        }

        $secretFields = $this->agentActingService->run($user, $tenantId, fn(): array => $this->secretFieldsOf($key));

        return array_map(
            fn(object $tool): ActingTool => new ActingTool($tool, $user, $tenantId, $key, $secretFields),
            $this->toolsFor($key, $user, $tenantId),
        );
    }

    /**
     * @return list<string>
     */
    public function overview(string $key, int $tenantId): array
    {
        if (! $this->agentRegistryService->has($key)) {
            return [__('The agent is not registered in this installation.')];
        }

        $user = $this->agentSettingsService->userFor($tenantId, $key);

        if ($user === null) {
            return [__('No tools: choose an agent user who is a member of the tenant.')];
        }

        $names = array_map(fn(object $tool): string => $tool->name(), $this->toolsFor($key, $user, $tenantId));
        $lines = $names;

        foreach ($this->agentRegistryService->resourcesOf($key) as $type) {
            $closed = ! $this->opens($type);

            foreach ($this->agentRegistryService->toolsOf($key, $type) ?? ($closed ? [$type] : []) as $named) {
                if (! in_array($named, $names, true)) {
                    $lines[] = $named . ' — ' . ($closed
                        ? __('not offered: the screens of :resource do not name the agent channel', ['resource' => $type])
                        : __('not offered: no screen names it for the agent channel, or the agent user may not use it'));
                }
            }
        }

        foreach (array_diff($this->agentRegistryService->settingsOf($key), $this->settingsRegistry->openFor(ResourceContext::AGENT)) as $settings) {
            $lines[] = __('Settings :key — not offered: their YAML does not name the agent channel', ['key' => $settings]);
        }

        return $lines === [] ? [__('No tools.')] : $lines;
    }

    /**
     * @return list<object>
     */
    private function toolsFor(string $key, NoerdUser $user, int $tenantId): array
    {
        $types = array_values(array_filter($this->agentRegistryService->resourcesOf($key), $this->opens(...)));

        return $this->agentActingService->run($user, $tenantId, function () use ($key, $types, $tenantId): array {
            $tools = [];

            foreach ($types as $type) {
                $named = $this->agentRegistryService->toolsOf($key, $type);

                foreach (app(ResourceTools::class)->for([$type], ResourceContext::AGENT, $tenantId) as $tool) {
                    if ($named === null || in_array($tool->name(), $named, true)) {
                        $tools[] = $tool;
                    }
                }
            }

            return [...$tools, ...app(SettingsTools::class)->for($this->agentRegistryService->settingsOf($key), ResourceContext::AGENT, $tenantId)];
        });
    }

    /**
     * The write-only and password fields of what the agent may use; the log stores none of their values.
     *
     * @return list<string>
     */
    private function secretFieldsOf(string $key): array
    {
        $names = [];
        $forms = [];

        foreach (array_filter($this->agentRegistryService->resourcesOf($key), $this->opens(...)) as $type) {
            $resource = $this->registry->get($type);

            foreach ($resource->fields() as $field) {
                if ($field->isWriteOnly()) {
                    $names[] = $field->name;
                }
            }

            foreach (array_column($this->resourceDirectory->actionsOf($resource::class), 'class') as $class) {
                if (is_subclass_of($class, Dialog::class)) {
                    $forms[] = DialogFields::config(app($class)->yaml(), ResourceContext::AGENT);
                }
            }
        }

        foreach (array_intersect($this->agentRegistryService->settingsOf($key), $this->settingsRegistry->openFor(ResourceContext::AGENT)) as $settings) {
            $forms[] = (array) ($this->settingsRegistry->get($settings)->layout()['fields'] ?? []);
        }

        LayoutFields::walk(array_merge(...$forms), function (array $field) use (&$names): void {
            $name = FieldNames::of($field);

            if ($name !== null && ($field['type'] ?? null) === 'password') {
                $names[] = $name;
            }
        });

        return array_values(array_unique($names));
    }

    private function opens(string $type): bool
    {
        return $this->registry->has($type) && $this->registry->get($type)->opensChannel(ResourceContext::AGENT);
    }
}
