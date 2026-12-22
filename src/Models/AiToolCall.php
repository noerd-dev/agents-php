<?php

declare(strict_types=1);

namespace Noerd\Agents\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Noerd\Models\NoerdUser;
use Noerd\Traits\NoerdModel;

/**
 * One tool call of an agent, its arguments with secrets redacted.
 */
class AiToolCall extends Model
{
    use NoerdModel;

    public const STATUS_OK = 'ok';

    public const STATUS_ERROR = 'error';

    public const UPDATED_AT = null;

    protected $table = 'noerd_ai_tool_calls';

    protected $guarded = [];

    public function run(): BelongsTo
    {
        return $this->belongsTo(AiRun::class, 'ai_run_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(NoerdUser::class, 'noerd_user_id');
    }

    protected function casts(): array
    {
        return [
            'arguments' => 'array',
        ];
    }
}
