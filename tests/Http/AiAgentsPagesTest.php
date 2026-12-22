<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Noerd\Agents\Models\AiAgentSetting;
use Noerd\Agents\Services\AgentRegistryService;
use Noerd\Agents\Tests\Concerns\CreatesAgentUsers;
use Noerd\Agents\Tests\Fixtures\ZzToolAgent;
use Noerd\Agents\Tests\TestCase;
use Noerd\Enums\Profile;
use Noerd\Models\NoerdTenant;
use Noerd\Models\NoerdUser;
use Noerd\Services\PicklistRegistryService;

uses(TestCase::class, RefreshDatabase::class, CreatesAgentUsers::class);

beforeEach(function (): void {
    $this->admin = actingAsNoerdUserForApp('ZZAGENTS', profile: Profile::Admin);
    $this->tenant = NoerdTenant::query()->findOrFail($this->admin->selected_tenant_id);
    app(AgentRegistryService::class)->register(ZzToolAgent::class, 'Zz notes', []);
});

it('keeps the page closed to a person who is no admin', function (): void {
    actingAsNoerdUserForApp('ZZAGENTS');

    $this->get(route('noerd-agents.ai-agents.index'))->assertForbidden();
});

it('offers only the agent users of the tenant and chooses one for an agent', function (): void {
    $agent = $this->zzAgentUser($this->tenant);
    $person = NoerdUser::factory()->create(['name' => 'Zz Person']);
    $this->tenant->addMember($person, Profile::User->value);
    $this->zzAgentUser(NoerdTenant::factory()->create());

    expect((app(PicklistRegistryService::class)->get('aiAgentUsers'))($this->tenant->id))->toBe([$agent->id => 'Zz Agent User']);

    $this->post(route('noerd-agents.ai-agents.store'), ['record' => ['agent' => 'ZzToolAgent', 'noerd_user_id' => $agent->id]])
        ->assertSessionHasNoErrors();

    expect(AiAgentSetting::query()->sole()->noerd_user_id)->toBe($agent->id);

    $this->get(route('noerd-agents.ai-agents.index'))
        ->assertInertia(fn(Assert $page) => $page->component('noerd-agents/AiAgentsList')->has('list.rows', 1))
        ->assertSee('Zz notes')
        ->assertSee('Zz Agent User');
});

it('shows on the form what the agent gets in the tenant', function (): void {
    $setting = AiAgentSetting::query()->create(['agent' => 'ZzToolAgent', 'noerd_user_id' => null]);

    $this->get(route('noerd-agents.ai-agents.edit', ['modelId' => $setting->id]))
        ->assertInertia(fn(Assert $page) => $page->where('detail.record.tools', fn(string $tools): bool => str_contains($tools, 'choose an agent user')));
});

it('refuses a person who is no agent user of the tenant', function (int $userId): void {
    $this->post(route('noerd-agents.ai-agents.store'), ['record' => ['agent' => 'ZzToolAgent', 'noerd_user_id' => $userId]])
        ->assertSessionHasErrors('noerd_user_id');

    expect(AiAgentSetting::query()->count())->toBe(0);
})->with([
    'a person' => [fn(): int => $this->admin->id],
    'an agent user of another tenant' => [fn(): int => $this->zzAgentUser(NoerdTenant::factory()->create())->id],
]);

it('takes an agent once per tenant and only a registered one', function (): void {
    $this->post(route('noerd-agents.ai-agents.store'), ['record' => ['agent' => 'ZzUnknownAgent']])->assertSessionHasErrors('agent');
    $this->post(route('noerd-agents.ai-agents.store'), ['record' => ['agent' => 'ZzToolAgent']])->assertSessionHasNoErrors();
    $this->post(route('noerd-agents.ai-agents.store'), ['record' => ['agent' => 'ZzToolAgent']])->assertSessionHasErrors('agent');
});
