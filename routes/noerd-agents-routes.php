<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Noerd\Agents\CustomPages\AiBudget;
use Noerd\Agents\CustomPages\AiConfirmationReview;
use Noerd\Agents\Resources\AiAgentResource;
use Noerd\Agents\Resources\AiConfirmationResource;
use Noerd\Agents\Resources\AiRunResource;
use Noerd\Agents\Resources\AiToolCallResource;
use Noerd\Helpers\RoutePrefix;

// The review of AI proposals belongs to no tenant app, so no app-access gate: who may decide is AiConfirmationService::mayDecide().

Route::group(['prefix' => RoutePrefix::path(), 'middleware' => ['noerd']], function (): void {
    Route::noerd('ai-confirmations', AiConfirmationResource::class)->name('noerd-agents.ai-confirmations')->except(['create', 'store', 'show', 'edit', 'update', 'destroy', 'changed']);
    Route::noerd('ai-confirmations/{modelId}/edit', AiConfirmationReview::class)->name('noerd-agents.ai-confirmations.edit');
});

Route::group(['prefix' => RoutePrefix::path('setup'), 'middleware' => ['noerd']], function (): void {
    Route::noerd('ai-budget', AiBudget::class)->name('noerd-agents.ai-budget');

    Route::noerd('ai-runs', AiRunResource::class)->name('noerd-agents.ai-runs')->except(['create', 'store', 'edit', 'update', 'destroy', 'changed']);

    Route::noerd('ai-tool-calls', AiToolCallResource::class)->name('noerd-agents.ai-tool-calls')->except(['create', 'store', 'edit', 'update', 'destroy', 'changed']);

    Route::noerd('ai-agents', AiAgentResource::class)->name('noerd-agents.ai-agents');
});
