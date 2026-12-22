<?php

declare(strict_types=1);

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\JsonSchema\JsonSchemaTypeFactory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Laravel\Ai\Tools\Request;
use Noerd\Agents\Models\AiToolCall;
use Noerd\Agents\Tests\Concerns\CreatesAgentUsers;
use Noerd\Agents\Tests\Fixtures\ZzActorTool;
use Noerd\Agents\Tests\TestCase;
use Noerd\Agents\Tools\ActingTool;
use Noerd\Helpers\NoerdAuth;
use Noerd\Helpers\TenantHelper;
use Noerd\Models\NoerdTenant;

uses(TestCase::class, RefreshDatabase::class, CreatesAgentUsers::class);

beforeEach(function (): void {
    $this->person = actingAsNoerdUserForApp('ZZACTING');
    $this->tenant = NoerdTenant::factory()->create();
    $this->agentUser = $this->zzAgentUser($this->tenant);

    $this->actingTool = fn(?Throwable $failure = null): ActingTool => new ActingTool(new ZzActorTool($failure), $this->agentUser, $this->tenant->id, 'ZzToolAgent', ['pin']);
    $this->loggedCall = fn(): AiToolCall => inTenant($this->tenant, fn(): AiToolCall => AiToolCall::query()->sole());
});

it('is described and run as the agent user in its tenant, the person of the request kept', function (): void {
    $actingTool = ($this->actingTool)();
    $actor = "Zz Agent User in {$this->tenant->id}";

    expect($actingTool->description())->toBe($actor)
        ->and(array_keys($actingTool->schema(new JsonSchemaTypeFactory())))->toBe([$actor])
        ->and($actingTool->handle(new Request([])))->toBe($actor)
        ->and(NoerdAuth::user()->is($this->person))->toBeTrue()
        ->and(TenantHelper::currentTenantId())->toBe((int) $this->person->selected_tenant_id);
});

it('logs the arguments of a call with the secrets redacted', function (): void {
    ($this->actingTool)()->handle(new Request(['title' => 'Zz', 'pin' => '1234', 'account' => ['api_key' => 'zz-key', 'password' => 'zz-password']]));

    $call = ($this->loggedCall)();

    expect($call->arguments)->toEqual(['title' => 'Zz', 'pin' => '[redacted]', 'account' => ['api_key' => '[redacted]', 'password' => '[redacted]']])
        ->and($call->tool)->toBe('zz_actor')
        ->and($call->agent)->toBe('ZzToolAgent')
        ->and($call->noerd_user_id)->toBe($this->agentUser->id)
        ->and($call->status)->toBe(AiToolCall::STATUS_OK);
});

it('logs an exception of the tool, passes it on and gives the request back to its person', function (): void {
    expect(fn() => ($this->actingTool)(new RuntimeException('Zz broken.'))->handle(new Request([])))->toThrow(RuntimeException::class, 'Zz broken.')
        ->and(($this->loggedCall)()->status)->toBe(AiToolCall::STATUS_ERROR)
        ->and(($this->loggedCall)()->message)->toBe('Zz broken.')
        ->and(NoerdAuth::user()->is($this->person))->toBeTrue();
});

it('logs a database error by its name, without its query', function (): void {
    $failure = new QueryException('testing', 'select * from "zz_salaries"', [], new RuntimeException('Zz'));

    expect(fn() => ($this->actingTool)($failure)->handle(new Request([])))->toThrow(QueryException::class)
        ->and(($this->loggedCall)()->message)->toBe('QueryException');
});

it('answers and reports the reason while the call cannot be logged', function (): void {
    Exceptions::fake();
    DB::connection()->beforeExecuting(function (string $query): void {
        if (str_starts_with($query, 'insert into') && str_contains($query, 'noerd_ai_tool_calls')) {
            throw new QueryException('testing', $query, [], new RuntimeException('Zz log is full.'));
        }
    });

    expect(($this->actingTool)()->handle(new Request([])))->toBe("Zz Agent User in {$this->tenant->id}");

    Exceptions::assertReported(QueryException::class);
});
