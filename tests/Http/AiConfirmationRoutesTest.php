<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Noerd\Agents\Tests\TestCase;
use Noerd\Helpers\NoerdAuth;
use Noerd\Models\NoerdTenant;
use Noerd\Models\NoerdUser;

uses(TestCase::class, RefreshDatabase::class);

it('sends a guest to the login', function (string $method, string $name, array $parameters): void {
    $this->call($method, route("noerd-agents.ai-confirmations.{$name}", $parameters))->assertRedirect(route('noerd.login'));
})->with([
    'inbox' => ['GET', 'index', []],
    'review' => ['GET', 'edit', ['modelId' => 1]],
    'decision on the review' => ['POST', 'edit.tool', ['modelId' => 1, 'tool' => 'approve']],
    'action of a proposal' => ['POST', 'action', ['modelId' => 1, 'action' => 'reject_ai_confirmation']],
]);

it('opens the inbox for a person of a tenant without any app', function (): void {
    $user = NoerdUser::factory()->withExampleTenant()->create();
    NoerdTenant::query()->findOrFail($user->selected_tenant_id)->tenantApps()->detach();

    $this->actingAs($user, NoerdAuth::GUARD)->get(route('noerd-agents.ai-confirmations.index'))->assertOk();
});

it('offers no route that writes a proposal as a record', function (string $operation): void {
    expect(Route::has("noerd-agents.ai-confirmations.{$operation}"))->toBeFalse();
})->with(['create', 'store', 'update', 'destroy']);
