<?php

declare(strict_types=1);

namespace Noerd\Agents\Models;

use Illuminate\Database\Eloquent\Model;
use Noerd\Traits\NoerdModel;

/**
 * A tenant's own monthly AI budget, written by the operator of the installation, never by the tenant.
 */
class AiUsageLimit extends Model
{
    use NoerdModel;

    protected $table = 'noerd_ai_usage_limits';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'monthly_limit_usd' => 'decimal:2',
            'unlimited' => 'boolean',
        ];
    }
}
