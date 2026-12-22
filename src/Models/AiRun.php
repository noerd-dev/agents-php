<?php

declare(strict_types=1);

namespace Noerd\Agents\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Noerd\Agents\Enums\AiRunStatus;
use Noerd\Models\NoerdUser;
use Noerd\Traits\NoerdModel;

class AiRun extends Model
{
    use NoerdModel;

    protected $table = 'noerd_ai_runs';

    protected $guarded = [];

    public function user(): BelongsTo
    {
        return $this->belongsTo(NoerdUser::class, 'noerd_user_id');
    }

    public function usages(): HasMany
    {
        return $this->hasMany(AiUsage::class);
    }

    public function toolCalls(): HasMany
    {
        return $this->hasMany(AiToolCall::class);
    }

    public function totalTokens(): int
    {
        return (int) $this->usages->sum('total_tokens');
    }

    /**
     * Four decimals, since a run usually costs fractions of a cent.
     */
    public function costUsd(): ?float
    {
        $priced = $this->usages->whereNotNull('cost_usd');

        if ($priced->isEmpty()) {
            return null;
        }

        return round((float) $priced->sum('cost_usd'), 4);
    }

    public function userName(): ?string
    {
        return $this->user?->name;
    }

    protected function casts(): array
    {
        return [
            'status' => AiRunStatus::class,
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }
}
