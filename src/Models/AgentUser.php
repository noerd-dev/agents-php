<?php

declare(strict_types=1);

namespace Noerd\Agents\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Noerd\Models\NoerdUser;

/**
 * Marks an account as an AI agent's: it acts for an agent and never signs in itself.
 */
class AgentUser extends Model
{
    protected $table = 'noerd_ai_agent_users';

    protected $guarded = [];

    public function user(): BelongsTo
    {
        return $this->belongsTo(NoerdUser::class, 'noerd_user_id');
    }
}
