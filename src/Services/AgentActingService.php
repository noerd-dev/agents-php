<?php

declare(strict_types=1);

namespace Noerd\Agents\Services;

use Closure;
use Noerd\Helpers\NoerdAuth;
use Noerd\Models\NoerdUser;
use Noerd\Services\TenantContextService;

/**
 * Runs work as an agent user in a tenant and restores the request's own person afterwards.
 */
final class AgentActingService
{
    /**
     * @template TResult
     *
     * @param  Closure(): TResult  $work
     * @return TResult
     */
    public function run(NoerdUser $user, int $tenantId, Closure $work): mixed
    {
        $guard = NoerdAuth::guard();
        $previous = $guard->hasUser() ? $guard->user() : null;
        $guard->setUser($user);

        try {
            return TenantContextService::run($tenantId, $work);
        } finally {
            $previous !== null ? $guard->setUser($previous) : $guard->forgetUser();
        }
    }
}
