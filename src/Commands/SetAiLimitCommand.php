<?php

declare(strict_types=1);

namespace Noerd\Agents\Commands;

use Illuminate\Console\Command;
use Noerd\Agents\Models\AiUsageLimit;
use Noerd\Agents\Services\AiBudgetService;
use Noerd\Models\NoerdTenant;
use Noerd\Services\TenantContextService;

class SetAiLimitCommand extends Command
{
    protected $signature = 'noerd-agents:set-limit
        {tenant : The id of the tenant}
        {usd? : The budget per calendar month in USD}
        {--unlimited : No limit for this tenant}
        {--default : Back to the limit of the installation (config noerd-agents.limits.monthly_usd)}';

    protected $description = 'Set the monthly AI budget of a tenant';

    public function handle(): int
    {
        $tenant = ctype_digit((string) $this->argument('tenant')) ? NoerdTenant::query()->find((int) $this->argument('tenant')) : null;
        $usd = $this->argument('usd');

        if ($tenant === null) {
            $this->error("There is no tenant [{$this->argument('tenant')}].");

            return self::FAILURE;
        }

        if (count(array_filter([$usd !== null, $this->option('unlimited'), $this->option('default')])) !== 1) {
            $this->error('Name one of: an amount in USD, --unlimited or --default.');

            return self::FAILURE;
        }

        if ($usd !== null && preg_match('/^\d{1,8}(\.\d{1,2})?$/', $usd) !== 1) {
            $this->error("[{$usd}] is no amount in USD, e.g. 50 or 12.50.");

            return self::FAILURE;
        }

        TenantContextService::run($tenant->id, fn() => $this->option('default')
            ? AiUsageLimit::query()->delete()
            : AiUsageLimit::query()->updateOrCreate(['tenant_id' => $tenant->id], ['monthly_limit_usd' => $usd, 'unlimited' => $this->option('unlimited')]));

        $limit = AiBudgetService::limitFor($tenant->id);
        $this->info("AI budget of {$tenant->name} per month: " . ($limit === null ? 'no limit' : number_format($limit, 2, '.', '') . ' USD') . '.');

        return self::SUCCESS;
    }
}
