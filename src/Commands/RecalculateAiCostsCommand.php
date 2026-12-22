<?php

declare(strict_types=1);

namespace Noerd\Agents\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Noerd\Agents\Helpers\AiPricing;

class RecalculateAiCostsCommand extends Command
{
    protected $signature = 'noerd-agents:recalculate-ai-costs
        {--since= : Only runs started on or after this date (default: first of the current month)}
        {--all : Every usage without a cost, regardless of the date}';

    protected $description = 'Fill the missing cost_usd of logged AI usages from the price table';

    public function handle(): int
    {
        $query = DB::table('noerd_ai_usages')
            ->join('noerd_ai_runs', 'noerd_ai_runs.id', '=', 'noerd_ai_usages.ai_run_id')
            ->whereNull('noerd_ai_usages.cost_usd')
            ->select('noerd_ai_usages.id', 'noerd_ai_usages.prompt_tokens', 'noerd_ai_usages.completion_tokens', 'noerd_ai_runs.provider', 'noerd_ai_runs.model');

        if (! $this->option('all')) {
            $since = $this->option('since') ? Carbon::parse($this->option('since')) : now()->startOfMonth();
            $query->where('noerd_ai_runs.started_at', '>=', $since);
        }

        $updated = 0;

        $query->chunkById(500, function ($rows) use (&$updated): void {
            foreach ($rows as $row) {
                $cost = AiPricing::charge($row->provider, $row->model, (int) $row->prompt_tokens, (int) $row->completion_tokens);

                if ($cost === null) {
                    continue;
                }

                DB::table('noerd_ai_usages')->where('id', $row->id)->update(['cost_usd' => $cost]);
                $updated++;
            }
        }, 'noerd_ai_usages.id', 'id');

        $this->info("Priced {$updated} AI usage(s).");

        return self::SUCCESS;
    }
}
