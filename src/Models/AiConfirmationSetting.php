<?php

declare(strict_types=1);

namespace Noerd\Agents\Models;

use Illuminate\Database\Eloquent\Model;
use Noerd\Services\TenantContextService;
use Noerd\Traits\NoerdModel;

/**
 * Whether a person has to approve a type of proposal in a tenant; a missing row means yes.
 */
class AiConfirmationSetting extends Model
{
    use NoerdModel;

    protected $table = 'noerd_ai_confirmation_settings';

    protected $guarded = [];

    public static function requiresConfirmation(int $tenantId, string $type): bool
    {
        $value = static::ofTenant($tenantId)
            ->where('type', $type)
            ->value('requires_confirmation');

        return $value === null ? true : (bool) $value;
    }

    public static function set(int $tenantId, string $type, bool $requiresConfirmation): void
    {
        TenantContextService::run($tenantId, fn(): self => static::query()->updateOrCreate(
            ['type' => $type],
            ['requires_confirmation' => $requiresConfirmation],
        ));
    }

    protected function casts(): array
    {
        return [
            'requires_confirmation' => 'boolean',
        ];
    }
}
