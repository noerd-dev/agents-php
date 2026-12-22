<?php

declare(strict_types=1);

namespace Noerd\Agents\Tests\Concerns;

use Noerd\Agents\Models\AgentUser;
use Noerd\Enums\Profile;
use Noerd\Models\NoerdTenant;
use Noerd\Models\NoerdUser;

trait CreatesAgentUsers
{
    protected function zzAgentUser(NoerdTenant $tenant, string $name = 'Zz Agent User'): NoerdUser
    {
        $user = NoerdUser::factory()->create(['name' => $name]);
        $tenant->addMember($user, Profile::User->value);
        AgentUser::query()->create(['noerd_user_id' => $user->id]);

        return $user;
    }
}
