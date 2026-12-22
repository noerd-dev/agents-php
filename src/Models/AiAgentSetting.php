<?php

declare(strict_types=1);

namespace Noerd\Agents\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Noerd\Models\NoerdUser;
use Noerd\Traits\NoerdModel;

/**
 * Which agent user an agent acts as in a tenant; an agent without a row has no tools.
 */
class AiAgentSetting extends Model
{
    use NoerdModel;

    protected $table = 'noerd_ai_agent_settings';

    protected $guarded = [];

    public function user(): BelongsTo
    {
        return $this->belongsTo(NoerdUser::class, 'noerd_user_id');
    }
}
