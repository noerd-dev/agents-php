<?php

declare(strict_types=1);

namespace Noerd\Agents\Services;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Noerd\Agents\Models\AgentUser;
use Noerd\Models\NoerdUser;

/**
 * The accounts of AI agents: they never sign in themselves, and only they may be chosen for an agent.
 */
final class AgentUserService
{
    /** @var array<int, bool> */
    private array $known = [];

    private static bool $installed = false;

    public function isAgent(NoerdUser|int $user): bool
    {
        $id = $user instanceof NoerdUser ? (int) $user->getKey() : $user;

        if ($id <= 0 || ! self::installed()) {
            return false;
        }

        return $this->known[$id] ??= AgentUser::query()->where('noerd_user_id', $id)->exists();
    }

    /**
     * An account that existed before, a person's, never becomes one.
     *
     * @throws ValidationException
     */
    public function mark(NoerdUser $user): void
    {
        if (! $user->wasRecentlyCreated && ! $this->isAgent($user)) {
            throw ValidationException::withMessages([
                'is_agent' => __('Only a new account can belong to an AI agent.'),
            ]);
        }

        AgentUser::query()->firstOrCreate(['noerd_user_id' => $user->getKey()]);
        $this->known[(int) $user->getKey()] = true;
    }

    /**
     * @return array<int, string>
     */
    public function membersOf(int $tenantId): array
    {
        return $this->memberAgents($tenantId)
            ->orderBy('name')
            ->get()
            ->mapWithKeys(fn(NoerdUser $user): array => [(int) $user->getKey() => (string) ($user->name ?: $user->loginName())])
            ->all();
    }

    public function isMemberAgent(int $userId, int $tenantId): bool
    {
        return $this->memberAgents($tenantId)->whereKey($userId)->exists();
    }

    /**
     * Only the answer yes is kept: a worker started before the migration must not take an agent for a person later.
     */
    private static function installed(): bool
    {
        return self::$installed = self::$installed || Schema::hasTable('noerd_ai_agent_users');
    }

    /**
     * @return Builder<NoerdUser>
     */
    private function memberAgents(int $tenantId): Builder
    {
        return NoerdUser::query()
            ->whereIn('id', AgentUser::query()->select('noerd_user_id'))
            ->whereHas('tenants', fn($query) => $query->whereKey($tenantId));
    }
}
