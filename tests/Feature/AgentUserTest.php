<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Noerd\Agents\Models\AgentUser;
use Noerd\Agents\Services\AgentUserService;
use Noerd\Agents\Tests\Concerns\CreatesAgentUsers;
use Noerd\Agents\Tests\TestCase;
use Noerd\Enums\Profile;
use Noerd\Helpers\NoerdAuth;
use Noerd\Models\NoerdTenant;
use Noerd\Models\NoerdUser;
use Noerd\Resources\ResourceContext;
use Noerd\Resources\ResourceGateway;

uses(TestCase::class, RefreshDatabase::class, CreatesAgentUsers::class);

beforeEach(function (): void {
    config(['noerd.features.username_login' => false]);
    $this->admin = actingAsNoerdUserForApp('ZZAGENTS', profile: Profile::Admin);
    $this->tenant = NoerdTenant::query()->findOrFail($this->admin->selected_tenant_id);
    $this->context = ResourceContext::screen(['fields' => [
        ['field' => 'name', 'type' => 'text'],
        ['field' => 'email', 'type' => 'email'],
        ['field' => 'locale', 'type' => 'text'],
        ['field' => 'format_locale', 'type' => 'text'],
        ['field' => 'send_password_reset_mail', 'type' => 'checkbox'],
        ['field' => 'memberships', 'type' => 'tenantAccess'],
        ['field' => 'is_agent', 'type' => 'checkbox'],
    ]]);
    $this->account = fn(bool $isAgent): array => [
        'name' => 'Zz Account',
        'email' => 'zz-account@agents.invalid',
        'locale' => 'en',
        'format_locale' => 'de-DE',
        'send_password_reset_mail' => false,
        'memberships' => [$this->tenant->id => ['has_access' => true, 'profile' => Profile::User->value]],
        'is_agent' => $isAgent,
    ];
});

it('makes a new account an agent user only when asked to', function (bool $isAgent): void {
    $created = app(ResourceGateway::class)->create('noerd_user', $this->context, ($this->account)($isAgent));
    app()->forgetScopedInstances();

    expect(app(AgentUserService::class)->isAgent($created))->toBe($isAgent)
        ->and(app(AgentUserService::class)->membersOf($this->tenant->id))->toBe($isAgent ? [$created->id => 'Zz Account'] : []);
})->with(['an agent' => true, 'a person' => false]);

it('never signs an agent user in, whatever the password', function (): void {
    $agentUser = $this->zzAgentUser($this->tenant);
    $agentUser->forceFill(['email' => 'zz-agent@agents.invalid', 'password' => bcrypt('secret-password')])->save();

    expect($agentUser->signInRefusal())->toContain('AI agent')
        ->and(NoerdAuth::guard()->validate(['login' => 'zz-agent@agents.invalid', 'password' => 'secret-password']))->toBeFalse();
});

it('recognises an agent user in a worker that was started before the migration', function (): void {
    $agentUser = $this->zzAgentUser($this->tenant);
    (new ReflectionProperty(AgentUserService::class, 'installed'))->setValue(null, false);
    // The rollback after the test needs the real schema builder.
    $this->beforeApplicationDestroyed(function (): void {
        $this->app->forgetInstance('db.schema');
        Schema::clearResolvedInstance('db.schema');
    });
    Schema::partialMock()->shouldReceive('hasTable')->with('noerd_ai_agent_users')->twice()->andReturn(false, true);

    expect((new AgentUserService())->isAgent($agentUser))->toBeFalse()
        ->and((new AgentUserService())->isAgent($agentUser))->toBeTrue();
});

it('tells in the record of an account whether it belongs to an agent', function (): void {
    $agentUser = $this->zzAgentUser($this->tenant);
    $gateway = app(ResourceGateway::class);

    expect($gateway->read('noerd_user', $this->context, $agentUser->id)['is_agent'])->toBeTrue()
        ->and($gateway->read('noerd_user', $this->context, $this->admin->id)['is_agent'])->toBeFalse();
});

it('leaves the account of a person a person, though the form sends the switch', function (): void {
    app(ResourceGateway::class)->update('noerd_user', $this->context, $this->admin->id, ['name' => 'Zz Renamed', 'is_agent' => true]);

    expect($this->admin->fresh()->name)->toBe('Zz Renamed')
        ->and(AgentUser::query()->count())->toBe(0);
});

it('refuses to mark an account that exists already', function (): void {
    expect(fn() => app(AgentUserService::class)->mark(NoerdUser::query()->findOrFail($this->admin->id)))->toThrow(ValidationException::class)
        ->and(AgentUser::query()->count())->toBe(0);
});
