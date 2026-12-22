<?php

declare(strict_types=1);

namespace Noerd\Agents\Services;

use Illuminate\Validation\ValidationException;
use Noerd\Agents\Models\AiAgentSetting;
use Noerd\Helpers\TenantHelper;
use Noerd\Models\NoerdUser;
use Noerd\Services\TenantContextService;

/**
 * Which agent user an agent acts as in a tenant.
 */
final class AgentSettingsService
{
    public function __construct(
        private readonly AgentRegistryService $agentRegistryService,
        private readonly AgentUserService $agentUserService,
    ) {}

    /**
     * Null while none is chosen, or the chosen one is no agent user or no member of the tenant.
     */
    public function userFor(int $tenantId, string $agentKey): ?NoerdUser
    {
        $userId = $this->userIdFor($tenantId, $agentKey);

        return $userId === null ? null : NoerdUser::query()->find($userId);
    }

    public function userIdFor(int $tenantId, string $agentKey): ?int
    {
        $userId = TenantContextService::run($tenantId, fn(): mixed => AiAgentSetting::query()
            ->where('agent', $agentKey)
            ->value('noerd_user_id'));

        return $userId !== null && $this->agentUserService->isMemberAgent((int) $userId, $tenantId) ? (int) $userId : null;
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    public function save(array $data, ?AiAgentSetting $setting = null): AiAgentSetting
    {
        $tenantId = TenantHelper::requireTenantId();
        $setting ??= new AiAgentSetting();

        if (! $setting->exists) {
            $agent = (string) ($data['agent'] ?? '');

            if (! $this->agentRegistryService->has($agent)) {
                throw ValidationException::withMessages(['agent' => __('No such agent.')]);
            }

            if (AiAgentSetting::query()->where('agent', $agent)->exists()) {
                throw ValidationException::withMessages(['agent' => __('A user is chosen for this agent already.')]);
            }

            $setting->agent = $agent;
        }

        if (array_key_exists('noerd_user_id', $data)) {
            $userId = $data['noerd_user_id'] === null || $data['noerd_user_id'] === '' ? null : (int) $data['noerd_user_id'];

            if ($userId !== null && ! $this->agentUserService->isMemberAgent($userId, $tenantId)) {
                throw ValidationException::withMessages(['noerd_user_id' => __('Choose an agent user who is a member of the tenant.')]);
            }

            $setting->noerd_user_id = $userId;
        }

        $setting->save();

        return $setting;
    }
}
