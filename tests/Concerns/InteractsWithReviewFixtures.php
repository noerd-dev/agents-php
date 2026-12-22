<?php

declare(strict_types=1);

namespace Noerd\Agents\Tests\Concerns;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Noerd\Agents\Confirmations\AiConfirmationHandler;
use Noerd\Agents\Models\AiConfirmation;
use Noerd\Agents\Tests\Fixtures\ZzRunHandler;

trait InteractsWithReviewFixtures
{
    /**
     * The detail YAML and the routes the review handlers name.
     */
    protected function zzReviewFixtures(bool $providerRequired = true): void
    {
        Route::middleware('web')->get('zz-agents/runs/{modelId}', fn(): string => 'zz run')->name('zz.run.detail');
        Route::middleware('web')->get('zz-agents/review-target', fn(): string => 'zz target')->name('zz.agents.review-target');
        app('router')->getRoutes()->refreshNameLookups();

        writeScreenYaml('zz-agents::zz-run-review', [
            'quickCreate' => true,
            'actions' => [
                ['label' => 'Zz Fill note', 'action' => 'zzFillNote', 'requiresId' => false],
                ['label' => 'Zz Target only', 'action' => 'zzTargetOnly', 'requiresId' => false],
                ['label' => 'Zz Open route', 'route' => 'zz.agents.review-target', 'requiresId' => false],
            ],
            'fields' => [
                ['field' => 'provider', 'label' => 'Zz Provider', 'type' => 'text', 'required' => $providerRequired],
                ['field' => 'note', 'label' => 'Zz Remark', 'type' => 'textarea'],
                ['field' => 'email', 'label' => 'Zz Email', 'type' => 'email'],
                ['field' => 'billingAddress.locality', 'label' => 'Zz City', 'type' => 'text'],
            ],
        ], 'detail');
    }

    protected function zzForgetReviewFixtures(): void
    {
        File::deleteDirectory(appConfigsPath('zz-agents'));
    }

    /**
     * An open proposal of a handler.
     *
     * @param  class-string<AiConfirmationHandler>  $handler
     * @param  array<string, mixed>  $payload
     */
    protected function zzProposal(int $tenantId, string $handler = ZzRunHandler::class, array $payload = ['provider' => 'anthropic'], ?Model $subject = null): AiConfirmation
    {
        $factory = AiConfirmation::factory()->ofType($handler::type(), $payload, $handler::scope());

        return ($subject === null ? $factory : $factory->about($subject))->create(['tenant_id' => $tenantId]);
    }

    /**
     * The headers of a write from a frame (a modal).
     *
     * @return array<string, string>
     */
    protected function zzFrame(): array
    {
        return ['X-Noerd-Frame' => 'modal', 'Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest'];
    }
}
