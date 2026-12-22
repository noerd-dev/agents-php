<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Laravel\Ai\Responses\Data\Meta;
use Laravel\Ai\Responses\Data\TextUsage;
use Laravel\Ai\Responses\Data\ToolCall;
use Laravel\Ai\Responses\TextResponse;
use Laravel\Ai\Tools\Request;
use Laravel\Ai\Tools\ToolNameResolver;
use Noerd\Agents\Enums\AiRunStatus;
use Noerd\Agents\Exceptions\AiBudgetExceededException;
use Noerd\Agents\Models\AiAgentSetting;
use Noerd\Agents\Models\AiRun;
use Noerd\Agents\Models\AiToolCall;
use Noerd\Agents\Models\AiUsage;
use Noerd\Agents\Models\AiUsageLimit;
use Noerd\Agents\Services\AgentRegistryService;
use Noerd\Agents\Services\AgentToolsService;
use Noerd\Agents\Services\AiRunLoggerService;
use Noerd\Agents\Tests\Concerns\CreatesAgentUsers;
use Noerd\Agents\Tests\Fixtures\ZzToolAgent;
use Noerd\Agents\Tests\TestCase;
use Noerd\Helpers\NoerdAuth;
use Noerd\Helpers\StaticConfigHelper;
use Noerd\Models\NoerdSettings;
use Noerd\Models\NoerdTenant;
use Noerd\Models\NoerdUser;
use Noerd\Resources\ModelResource;
use Noerd\Resources\ResourceRegistry;
use Noerd\Settings\Settings;
use Noerd\Settings\SettingsRegistry;
use Noerd\Traits\BelongsToTenant;

uses(TestCase::class, RefreshDatabase::class, CreatesAgentUsers::class);

class ZzAgentNote extends Model
{
    use BelongsToTenant;

    protected $table = 'zz_agent_notes';

    protected $guarded = [];
}

class ZzAgentNoteResource extends ModelResource
{
    protected string|false|null $detailYaml = 'zzagents::zz-agent-note-detail';

    protected string|false|null $listYaml = 'zzagents::zz-agent-notes-list';

    public static function model(): string
    {
        return ZzAgentNote::class;
    }
}

class ZzAgentSettings extends Settings
{
    protected ?string $yaml = 'zzagents::zz-agent-settings';

    public function model(): string
    {
        return NoerdSettings::class;
    }
}

/**
 * @param  list<string>  $channels
 */
function zzRegisterAgentNotes(array $channels): void
{
    app(ResourceRegistry::class)->register(ZzAgentNoteResource::class, 'zz_agent_note', [
        'plural' => 'zz_agent_notes',
        'label' => 'note',
        'channels' => $channels,
        'fields' => ['title' => ['type' => 'string', 'required' => true, 'max' => 50]],
    ]);
}

/**
 * @param  list<string>  $channels
 */
function zzRegisterAgentSettings(array $channels): void
{
    writeScreenYaml('zzagents::zz-agent-settings', ['channels' => $channels, 'fields' => [['field' => 'currency', 'type' => 'text']]], 'settings');
    StaticConfigHelper::flushRuntimeCaches();
    app(SettingsRegistry::class)->register('zz-agent-settings', ZzAgentSettings::class);
}

function zzChooseAgentUser(NoerdTenant $tenant, NoerdUser $user): void
{
    inTenant($tenant, fn() => AiAgentSetting::query()->create(['agent' => 'ZzToolAgent', 'noerd_user_id' => $user->id]));
}

/**
 * @return array<string, object>
 */
function zzAgentTools(int $tenantId): array
{
    return collect(app(AgentToolsService::class)->for(ZzToolAgent::class, $tenantId))
        ->keyBy(fn($tool) => ToolNameResolver::resolve($tool))
        ->all();
}

beforeEach(function (): void {
    $this->tenant = NoerdTenant::factory()->create();

    Schema::create('zz_agent_notes', function (Blueprint $table): void {
        $table->temporary();
        $table->id();
        $table->foreignId('tenant_id');
        $table->string('title');
        $table->timestamps();
    });

    writeScreenYaml('zzagents::zz-agent-note-detail', ['fields' => [['field' => 'title', 'type' => 'text']]], 'detail');
    writeScreenYaml('zzagents::zz-agent-notes-list', ['columns' => [['field' => 'title']]]);
    StaticConfigHelper::flushRuntimeCaches();

    zzRegisterAgentNotes(['api', 'mcp', 'agent']);
    app(AgentRegistryService::class)->register(ZzToolAgent::class, 'Zz notes', ['zz_agent_note']);
});

afterEach(function (): void {
    File::deleteDirectory(appConfigsPath('zzagents'));
    StaticConfigHelper::flushRuntimeCaches();
});

it('gives an agent no tools while the tenant chose no agent user for it', function (): void {
    expect(zzAgentTools($this->tenant->id))->toBe([]);
});

it('gives an agent no tools while its agent user is no member of the tenant', function (): void {
    zzChooseAgentUser($this->tenant, $this->zzAgentUser(NoerdTenant::factory()->create()));

    expect(zzAgentTools($this->tenant->id))->toBe([]);
});

it('writes directly as the agent user, logged under the run', function (): void {
    $agent = $this->zzAgentUser($this->tenant);
    zzChooseAgentUser($this->tenant, $agent);
    $tools = zzAgentTools($this->tenant->id);

    expect(array_keys($tools))->toContain('list_zz_agent_notes', 'create_zz_agent_note');

    $answer = AiRunLoggerService::track(
        agentClass: ZzToolAgent::class,
        callback: fn(): string => $tools['create_zz_agent_note']->handle(new Request(['title' => 'Written by the agent'])),
        tenantId: $this->tenant->id,
    );

    $run = inTenant($this->tenant, fn() => AiRun::query()->sole());
    $call = inTenant($this->tenant, fn() => AiToolCall::query()->sole());

    expect($answer)->toContain('Written by the agent')
        ->and(inTenant($this->tenant, fn() => ZzAgentNote::query()->sole()->title))->toBe('Written by the agent')
        ->and($run->noerd_user_id)->toBe($agent->id)
        ->and($call->ai_run_id)->toBe($run->id)
        ->and($call->noerd_user_id)->toBe($agent->id)
        ->and($call->tool)->toBe('create_zz_agent_note')
        ->and($call->status)->toBe(AiToolCall::STATUS_OK)
        ->and(NoerdAuth::user())->toBeNull();
});

it('refuses what the agent user may not do and logs the refusal', function (): void {
    $agent = $this->zzAgentUser($this->tenant);
    zzChooseAgentUser($this->tenant, $agent);
    Gate::define('noerd.object-create', fn(NoerdUser $user): bool => ! $user->is($agent));

    $answer = zzAgentTools($this->tenant->id)['create_zz_agent_note']->handle(new Request(['title' => 'Denied']));

    expect($answer)->toContain('This action is unauthorized.')
        ->and(inTenant($this->tenant, fn() => ZzAgentNote::query()->count()))->toBe(0)
        ->and(inTenant($this->tenant, fn() => AiToolCall::query()->sole()->status))->toBe(AiToolCall::STATUS_ERROR);
});

it('offers an agent only the resources its registration names and that open the agent channel', function (): void {
    zzChooseAgentUser($this->tenant, $this->zzAgentUser($this->tenant));
    $names = collect((new ZzToolAgent($this->tenant->id))->tools())->map(fn($tool) => ToolNameResolver::resolve($tool));

    expect($names)->toContain('create_zz_agent_note')
        ->and($names->every(fn(string $name): bool => str_contains($name, 'zz_agent_note')))->toBeTrue();

    zzRegisterAgentNotes(['api', 'mcp']);

    expect(zzAgentTools($this->tenant->id))->toBe([]);
});

it('gives an agent only the tools its registration names of a resource', function (): void {
    zzChooseAgentUser($this->tenant, $this->zzAgentUser($this->tenant));
    app(AgentRegistryService::class)->register(ZzToolAgent::class, 'Zz notes', ['zz_agent_note' => ['create_zz_agent_note', 'archive_zz_agent_note']]);
    $overview = app(AgentToolsService::class)->overview('ZzToolAgent', $this->tenant->id);

    expect(array_keys(zzAgentTools($this->tenant->id)))->toBe(['create_zz_agent_note'])
        ->and($overview)->toHaveCount(2)
        ->and($overview[0])->toBe('create_zz_agent_note')
        ->and($overview[1])->toStartWith('archive_zz_agent_note — ');
});

it('says why an agent has no tools', function (): void {
    $agentToolsService = app(AgentToolsService::class);

    expect($agentToolsService->overview('ZzUnknownAgent', $this->tenant->id)[0])->toContain('not registered')
        ->and($agentToolsService->overview('ZzToolAgent', $this->tenant->id)[0])->toContain('choose an agent user');
});

it('gives an agent the settings its registration names while their YAML opens the agent channel', function (array $channels, array $settings, array $tools): void {
    zzChooseAgentUser($this->tenant, $this->zzAgentUser($this->tenant));
    zzRegisterAgentSettings($channels);
    app(AgentRegistryService::class)->register(ZzToolAgent::class, 'Zz notes', settings: $settings);

    expect(array_keys(zzAgentTools($this->tenant->id)))->toBe($tools);
})->with([
    'opened and named' => [['screen', 'mcp', 'agent'], ['zz-agent-settings'], ['describe_settings', 'get_settings', 'update_settings']],
    'opened, not named' => [['screen', 'mcp', 'agent'], [], []],
    'named, open to MCP only' => [['screen', 'mcp'], ['zz-agent-settings'], []],
]);

it('names the settings an agent does not get, with the reason', function (): void {
    zzChooseAgentUser($this->tenant, $this->zzAgentUser($this->tenant));
    zzRegisterAgentSettings(['screen', 'mcp']);
    app(AgentRegistryService::class)->register(ZzToolAgent::class, 'Zz notes', settings: ['zz-agent-settings']);

    expect(app(AgentToolsService::class)->overview('ZzToolAgent', $this->tenant->id))->toHaveCount(1)
        ->sequence(fn($line) => $line->toContain('zz-agent-settings')->toContain('agent channel'));
});

it('changes only the settings the registration names', function (): void {
    zzChooseAgentUser($this->tenant, $this->zzAgentUser($this->tenant));
    zzRegisterAgentSettings(['agent']);
    app(AgentRegistryService::class)->register(ZzToolAgent::class, 'Zz notes', settings: ['zz-agent-settings']);
    $update = zzAgentTools($this->tenant->id)['update_settings'];

    expect($update->handle(new Request(['key' => 'zz-agent-settings', 'values' => ['currency' => 'CHF']])))->toContain('CHF')
        ->and($update->handle(new Request(['key' => 'system', 'values' => ['currency' => 'USD']])))->toContain('no settings')
        ->and(NoerdSettings::forTenant($this->tenant->id)->currency)->toBe('CHF');
});

it('counts a run of several steps step by step', function (): void {
    config(['noerd-agents.pricing.models.zz' => ['zz-model' => ['input' => 1.0, 'output' => 2.0]]]);
    zzChooseAgentUser($this->tenant, $this->zzAgentUser($this->tenant));
    ZzToolAgent::fake([
        new ToolCall('call-1', 'create_zz_agent_note', ['title' => 'Found by the agent']),
        new TextResponse('Done.', new TextUsage(1_000_000, 500_000), new Meta('zz', 'zz-model')),
    ]);

    AiRunLoggerService::track(ZzToolAgent::class, fn() => (new ZzToolAgent($this->tenant->id))->prompt('search'), tenantId: $this->tenant->id);

    $run = inTenant($this->tenant, fn() => AiRun::query()->sole());

    expect(AiUsage::query()->where('ai_run_id', $run->id)->count())->toBe(2)
        ->and((float) AiUsage::query()->where('ai_run_id', $run->id)->sum('cost_usd'))->toBe(2.0)
        ->and($run->model)->toBe('zz-model')
        ->and(inTenant($this->tenant, fn() => ZzAgentNote::query()->sole()->title))->toBe('Found by the agent');
});

it('keeps what a run used and starts no further step once the budget is gone', function (): void {
    zzChooseAgentUser($this->tenant, $this->zzAgentUser($this->tenant));
    ZzToolAgent::fake([
        function (): ToolCall {
            inTenant($this->tenant, fn() => AiUsageLimit::query()->create(['monthly_limit_usd' => 0]));

            return new ToolCall('call-1', 'create_zz_agent_note', ['title' => 'First']);
        },
        new ToolCall('call-2', 'create_zz_agent_note', ['title' => 'Never written']),
    ]);

    expect(fn() => AiRunLoggerService::track(ZzToolAgent::class, fn() => (new ZzToolAgent($this->tenant->id))->prompt('search'), tenantId: $this->tenant->id))
        ->toThrow(AiBudgetExceededException::class);

    $run = inTenant($this->tenant, fn() => AiRun::query()->sole());

    expect($run->status)->toBe(AiRunStatus::Failed)
        ->and(AiUsage::query()->where('ai_run_id', $run->id)->count())->toBe(1)
        ->and(inTenant($this->tenant, fn() => ZzAgentNote::query()->pluck('title')->all()))->toBe(['First']);
});

it('logs a stream as running until it was read, with its steps and tool calls', function (): void {
    config(['noerd-agents.pricing.models.zz' => ['zz-model' => ['input' => 1.0, 'output' => 2.0]]]);
    zzChooseAgentUser($this->tenant, $this->zzAgentUser($this->tenant));
    ZzToolAgent::fake([
        new ToolCall('call-1', 'create_zz_agent_note', ['title' => 'Streamed']),
        new TextResponse('Done.', new TextUsage(1_000_000, 500_000), new Meta('zz', 'zz-model')),
    ]);
    $run = fn(): AiRun => inTenant($this->tenant, fn(): AiRun => AiRun::query()->sole());

    $stream = AiRunLoggerService::track(ZzToolAgent::class, fn() => (new ZzToolAgent($this->tenant->id))->stream('search'), tenantId: $this->tenant->id);

    expect($run()->status)->toBe(AiRunStatus::Running)
        ->and($run()->finished_at)->toBeNull();

    $stream->each(fn() => null);

    expect($run()->status)->toBe(AiRunStatus::Completed)
        ->and($run()->finished_at)->not->toBeNull()
        ->and(AiUsage::query()->where('ai_run_id', $run()->id)->count())->toBe(2)
        ->and((int) AiUsage::query()->where('ai_run_id', $run()->id)->sum('prompt_tokens'))->toBe(1_000_000)
        ->and(inTenant($this->tenant, fn() => AiToolCall::query()->sole()->ai_run_id))->toBe($run()->id)
        ->and(AiRunLoggerService::currentRunId())->toBeNull();
});

it('ends a stream before its next step once the budget is gone', function (): void {
    zzChooseAgentUser($this->tenant, $this->zzAgentUser($this->tenant));
    ZzToolAgent::fake([
        function (): ToolCall {
            inTenant($this->tenant, fn() => AiUsageLimit::query()->create(['monthly_limit_usd' => 0]));

            return new ToolCall('call-1', 'create_zz_agent_note', ['title' => 'First']);
        },
        new ToolCall('call-2', 'create_zz_agent_note', ['title' => 'Never written']),
    ]);
    $stream = AiRunLoggerService::track(ZzToolAgent::class, fn() => (new ZzToolAgent($this->tenant->id))->stream('search'), tenantId: $this->tenant->id);

    expect(fn() => $stream->each(fn() => null))->toThrow(AiBudgetExceededException::class)
        ->and(inTenant($this->tenant, fn() => AiRun::query()->sole()->status))->toBe(AiRunStatus::Failed)
        ->and(inTenant($this->tenant, fn() => ZzAgentNote::query()->pluck('title')->all()))->toBe(['First']);
});

it('logs no value of a write-only field, whatever its name', function (): void {
    app(ResourceRegistry::class)->register(ZzAgentNoteResource::class, 'zz_agent_note', [
        'plural' => 'zz_agent_notes',
        'label' => 'note',
        'channels' => ['agent'],
        'fields' => ['title' => ['type' => 'string', 'writeOnly' => true]],
    ]);
    zzChooseAgentUser($this->tenant, $this->zzAgentUser($this->tenant));

    zzAgentTools($this->tenant->id)['create_zz_agent_note']->handle(new Request(['title' => 'Zz confidential']));

    expect(inTenant($this->tenant, fn() => AiToolCall::query()->sole()->arguments))->toBe(['title' => '[redacted]']);
});
