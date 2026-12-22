<?php

declare(strict_types=1);

namespace Noerd\Agents\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\Relations\Relation;
use Noerd\Agents\Enums\AiConfirmationStatus;
use Noerd\Traits\NoerdModel;

/**
 * An action an AI agent proposed and a person has to approve.
 */
class AiConfirmation extends Model
{
    use NoerdModel;

    protected $table = 'noerd_ai_confirmations';

    protected $guarded = [];

    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * Null while its model class is not installed; read the subject through this, never `->subject`.
     */
    public function subjectRecord(): ?Model
    {
        if ($this->subject_type === null) {
            return null;
        }

        $class = Relation::getMorphedModel($this->subject_type) ?? $this->subject_type;

        return class_exists($class) ? $this->subject : null;
    }

    public function result(): MorphTo
    {
        return $this->morphTo();
    }

    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', AiConfirmationStatus::Pending->value);
    }

    public function scopeInScope(Builder $query, string $scope): Builder
    {
        return $query->where('scope', $scope);
    }

    public function isPending(): bool
    {
        return $this->status === AiConfirmationStatus::Pending;
    }

    /**
     * An open proposal is not: applying it at once failed.
     */
    public function wasAppliedAutomatically(): bool
    {
        return $this->auto_applied && $this->status === AiConfirmationStatus::Approved;
    }

    protected function casts(): array
    {
        return [
            'status' => AiConfirmationStatus::class,
            'payload' => 'array',
            'auto_applied' => 'boolean',
            'decided_at' => 'datetime',
        ];
    }
}
