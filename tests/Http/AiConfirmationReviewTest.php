<?php

declare(strict_types=1);

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Gate;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Noerd\Agents\Confirmations\AiConfirmationRegistryService;
use Noerd\Agents\Confirmations\AiConfirmationReviewService;
use Noerd\Agents\Confirmations\AiConfirmationService;
use Noerd\Agents\Data\ReviewForm;
use Noerd\Agents\Enums\AiConfirmationStatus;
use Noerd\Agents\Models\AiConfirmation;
use Noerd\Agents\Models\AiRun;
use Noerd\Agents\Tests\Concerns\CreatesAiRuns;
use Noerd\Agents\Tests\Concerns\InteractsWithReviewFixtures;
use Noerd\Agents\Tests\Fixtures\ZzFormActionHandler;
use Noerd\Agents\Tests\Fixtures\ZzGivenFormHandler;
use Noerd\Agents\Tests\Fixtures\ZzOtherScopeHandler;
use Noerd\Agents\Tests\Fixtures\ZzRunHandler;
use Noerd\Agents\Tests\TestCase;
use Noerd\Data\RelationFieldDefinition;
use Noerd\Helpers\AccessHelper;
use Noerd\Helpers\NoerdAuth;
use Noerd\Models\NoerdUser;
use Noerd\Services\RelationFieldRegistryService;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

uses(TestCase::class, RefreshDatabase::class, CreatesAiRuns::class, InteractsWithReviewFixtures::class);

/**
 * Every field entry of the presented panels.
 *
 * @return list<array<string, mixed>>
 */
function zzReviewFields(array $panels): array
{
    $fields = [];
    $walk = function (array $node) use (&$walk, &$fields): void {
        if (($node['kind'] ?? null) === 'field') {
            $fields[] = $node;
        }

        foreach ($node as $child) {
            if (is_array($child)) {
                $walk($child);
            }
        }
    };
    $walk($panels);

    return $fields;
}

/**
 * @return list<string>
 */
function zzHighlightedFields(TestResponse $response): array
{
    $fields = zzReviewFields($response->inertiaProps('review.detail.form.panels'));

    return array_values(array_column(array_filter($fields, fn(array $field): bool => $field['highlighted']), 'name'));
}

function zzReviewUrl(AiConfirmation $proposal, bool $absolute = true): string
{
    return route('noerd-agents.ai-confirmations.edit', ['modelId' => $proposal->id], $absolute);
}

function zzDecideUrl(AiConfirmation $proposal, string $decision, bool $absolute = true): string
{
    return route('noerd-agents.ai-confirmations.edit.tool', ['modelId' => $proposal->id, 'tool' => $decision], $absolute);
}

/**
 * An open proposal that is reviewed in the given form, or fails with the given exception when it is applied.
 */
function zzProposalReviewedIn(?ReviewForm $form, ?Throwable $failure = null): AiConfirmation
{
    app()->instance(ZzGivenFormHandler::class, new ZzGivenFormHandler($form, $failure));

    return test()->zzProposal(test()->tenantId, ZzGivenFormHandler::class);
}

beforeEach(function (): void {
    $this->user = NoerdUser::factory()->withExampleTenant()->create();
    $this->actingAs($this->user, NoerdAuth::GUARD);
    $this->tenantId = $this->user->selected_tenant_id;

    $aiConfirmationRegistryService = app(AiConfirmationRegistryService::class);
    $aiConfirmationRegistryService->register(ZzRunHandler::class);
    $aiConfirmationRegistryService->register(ZzOtherScopeHandler::class);
    $aiConfirmationRegistryService->register(ZzFormActionHandler::class);
    $aiConfirmationRegistryService->register(ZzGivenFormHandler::class);

    $this->zzReviewFixtures();
});

afterEach(function (): void {
    $this->zzForgetReviewFixtures();
});

it('renders the target detail YAML as its own form, with the proposed field highlighted', function (): void {
    $proposal = $this->zzProposal($this->tenantId);

    $response = $this->get(zzReviewUrl($proposal))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->component('noerd-agents/AiConfirmationReview')
            ->where('review.confirmation.status', 'pending')
            ->where('review.confirmation.hasForm', true)
            ->where('review.confirmation.mayDecide', true)
            ->where('review.confirmation.info.0.value', 'Runs cannot be edited here.')
            ->where('review.detail.record.provider', 'anthropic')
            ->where('review.detail.page.modelId', null)
            ->where('review.detail.page.canSave', true)
            ->where('review.detail.urls.save', zzDecideUrl($proposal, 'approve', absolute: false)));

    $labels = array_column(array_column(zzReviewFields($response->inertiaProps('review.detail.form.panels')), 'field'), 'label');

    expect($labels)->toContain('Zz Provider', 'Zz Remark', 'Zz City')
        ->and(zzHighlightedFields($response))->toBe(['provider']);
});

it('holds a key for every field of the layout, even those the proposal says nothing about', function (): void {
    $record = $this->get(zzReviewUrl($this->zzProposal($this->tenantId)))->inertiaProps('review.detail.record');

    expect($record)->toHaveKeys(['provider', 'note', 'email', 'billingAddress'])
        ->and($record['note'])->toBeNull()
        ->and($record['billingAddress'])->toHaveKey('locality')
        ->and($record['provider'])->toBe('anthropic');
});

it('shows the document the proposal was read off', function (): void {
    $proposal = $this->zzProposal($this->tenantId, payload: ['provider' => 'anthropic', 'document_url' => 'https://example.test/zz-scan.pdf']);

    $this->get(zzReviewUrl($proposal))
        ->assertInertia(fn(Assert $page) => $page->where('review.confirmation.documents', [[
            'url' => 'https://example.test/zz-scan.pdf',
            'name' => 'zz-scan.pdf',
            'kind' => 'pdf',
            'thumbnailUrl' => 'https://example.test/zz-scan.jpg',
        ]]));

    $this->get(zzReviewUrl($this->zzProposal($this->tenantId)))
        ->assertInertia(fn(Assert $page) => $page->has('review.confirmation.documents', 0));
});

it('approves with the values the reviewer left in the form', function (): void {
    $proposal = $this->zzProposal($this->tenantId);

    $this->postJson(zzDecideUrl($proposal, 'approve'), ['record' => ['provider' => 'openai']], $this->zzFrame())
        ->assertOk()
        ->assertJson(['redirect' => null, 'flash' => ['message' => 'Approved']]);

    $run = AiRun::query()->sole();

    expect($run->provider)->toBe('openai')
        ->and($proposal->fresh()->status)->toBe(AiConfirmationStatus::Approved)
        ->and($proposal->fresh()->result_id)->toBe($run->id);
});

it('validates the fields of the layout and names those that are missing', function (): void {
    $proposal = $this->zzProposal($this->tenantId, payload: ['provider' => '']);

    $this->postJson(zzDecideUrl($proposal, 'approve'), ['record' => ['provider' => '', 'email' => 'no address']], $this->zzFrame())
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['provider', 'email', 'review'])
        ->assertJsonPath('errors.review.0', fn(string $message): bool => str_contains($message, 'Zz Provider'));

    expect($proposal->fresh()->status)->toBe(AiConfirmationStatus::Pending);
});

it('asks to check a value that is filled in but wrong, instead of calling it missing', function (): void {
    $this->postJson(zzDecideUrl($this->zzProposal($this->tenantId), 'approve'), ['record' => ['email' => 'no address']], $this->zzFrame())
        ->assertUnprocessable()
        ->assertJsonPath('errors.review.0', 'Not saved — please check these fields: Zz Email');
});

it('demands a required field only while its condition shows it', function (): void {
    writeScreenYaml('zz-agents::zz-conditional', ['fields' => [
        ['field' => 'status', 'type' => 'text'],
        ['field' => 'model', 'label' => 'Zz Model', 'type' => 'text', 'required' => true, 'showIf' => ['field' => 'status', 'value' => 'failed']],
    ]], 'detail');
    $proposal = zzProposalReviewedIn(new ReviewForm('zz-agents::zz-conditional', AiRun::class));

    $this->postJson(zzDecideUrl($proposal, 'approve'), ['record' => ['status' => 'failed']], $this->zzFrame())
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['model', 'review']);

    $this->postJson(zzDecideUrl($proposal, 'approve'), ['record' => ['status' => 'completed']], $this->zzFrame())->assertOk();

    expect($proposal->fresh()->status)->toBe(AiConfirmationStatus::Approved);
});

it('never writes a key the form does not show', function (): void {
    $proposal = $this->zzProposal($this->tenantId);

    $this->postJson(zzDecideUrl($proposal, 'approve'), ['record' => ['provider' => 'openai', 'status' => 'failed', 'tenant_id' => 999]], $this->zzFrame())
        ->assertOk();

    expect($proposal->fresh()->payload)->toHaveKey('provider', 'openai')->not->toHaveKeys(['status', 'tenant_id']);
});

it('fills a correction with the stored record and highlights only what would change', function (): void {
    writeScreenYaml('zz-agents::zz-correction', ['fields' => [
        ['field' => 'agent', 'type' => 'text'],
        ['field' => 'provider', 'type' => 'text'],
        ['field' => 'model', 'type' => 'text'],
    ]], 'detail');
    $run = $this->zzAiRun($this->tenantId, ['agent' => 'ZzStoredAgent', 'provider' => 'anthropic', 'model' => 'zz-model']);
    $proposal = zzProposalReviewedIn(new ReviewForm('zz-agents::zz-correction', AiRun::class, ['provider' => 'openai', 'model' => 'zz-model'], modelId: $run->id));

    $response = $this->get(zzReviewUrl($proposal))
        ->assertInertia(fn(Assert $page) => $page
            ->where('review.detail.record.agent', 'ZzStoredAgent')
            ->where('review.detail.record.provider', 'openai'));

    expect(zzHighlightedFields($response))->toBe(['provider']);
});

it('hides the stored values of a record from a person who may not read it', function (): void {
    $run = $this->zzAiRun($this->tenantId, ['provider' => 'zz-stored-value']);
    $proposal = zzProposalReviewedIn(new ReviewForm('zz-agents::zz-run-review', AiRun::class, ['note' => 'Zz note'], modelId: $run->id));

    $this->get(zzReviewUrl($proposal))->assertOk()->assertSee('zz-stored-value');

    Gate::define(AccessHelper::OBJECT_READ_GATE, fn(NoerdUser $user, string $modelClass): bool => $modelClass !== AiRun::class);

    $this->get(zzReviewUrl($proposal))
        ->assertOk()
        ->assertDontSee('zz-stored-value')
        ->assertInertia(fn(Assert $page) => $page->where('review.detail', null)->where('review.confirmation.hasForm', false));
});

it('hands out only the fields of the form, a stored secret empty, and keeps the secret on approval', function (): void {
    writeScreenYaml('zz-agents::zz-secret', ['fields' => [
        ['field' => 'provider', 'type' => 'text'],
        ['field' => 'model', 'type' => 'password'],
    ]], 'detail');
    $run = $this->zzAiRun($this->tenantId, ['agent' => 'ZzUnseenAgent', 'provider' => 'anthropic', 'model' => 'zz-secret']);
    $proposal = zzProposalReviewedIn(new ReviewForm('zz-agents::zz-secret', AiRun::class, ['provider' => 'openai'], modelId: $run->id));

    $response = $this->get(zzReviewUrl($proposal))->assertDontSee('ZzUnseenAgent')->assertDontSee('zz-secret"', escape: false);

    expect($response->inertiaProps('review.detail.record'))->toBe(['provider' => 'openai', 'model' => null])
        ->and(app(AiConfirmationReviewService::class)->formValues($proposal))->toBe(['provider' => 'openai', 'model' => null]);

    $this->postJson(zzDecideUrl($proposal, 'approve'), ['record' => ['provider' => 'openai', 'model' => null]], $this->zzFrame())->assertOk();

    expect($proposal->fresh()->payload)->toMatchArray(['provider' => 'openai', 'model' => 'zz-secret']);
});

it('calls a related record by the title of the proposal where the relation field knows none', function (): void {
    app(RelationFieldRegistryService::class)->register('zzRunRelation', new RelationFieldDefinition(listRoute: 'zz.agents.review-target'));
    app(RelationFieldRegistryService::class)->register('zzUserRelation', new RelationFieldDefinition(listRoute: 'zz.agents.review-target', modelClass: NoerdUser::class, titleResolver: fn(NoerdUser $user): string => $user->name));
    writeScreenYaml('zz-agents::zz-relations', ['fields' => [
        ['field' => 'run_id', 'type' => 'zzRunRelation'],
        ['field' => 'user_id', 'type' => 'zzUserRelation'],
        ['field' => 'parent_id', 'type' => 'zzRunRelation'],
    ]], 'detail');
    $proposal = zzProposalReviewedIn(new ReviewForm(
        'zz-agents::zz-relations',
        AiRun::class,
        ['run_id' => 7, 'user_id' => $this->user->id],
        relationTitles: ['run_id' => 'Zz Run seven', 'user_id' => 'Zz Somebody', 'parent_id' => 'Zz Nobody'],
    ));

    $fields = zzReviewFields($this->get(zzReviewUrl($proposal))->assertOk()->inertiaProps('review.detail.form.panels'));

    expect(array_map(fn(array $field): string => $field['extra']['relation']['title'], array_column($fields, null, 'name')))
        ->toBe(['run_id' => 'Zz Run seven', 'user_id' => $this->user->name, 'parent_id' => '']);
});

it('highlights nothing in a form without proposed values', function (): void {
    $response = $this->get(zzReviewUrl(zzProposalReviewedIn(new ReviewForm('zz-agents::zz-run-review', AiRun::class))))->assertOk();

    expect(zzHighlightedFields($response))->toBe([]);
});

it('asks the permission the reviewed record needs', function (bool $stored, string $needed, string $unrelated): void {
    $modelId = $stored ? $this->zzAiRun($this->tenantId)->id : null;
    $proposal = zzProposalReviewedIn(new ReviewForm('zz-agents::zz-run-review', AiRun::class, ['provider' => 'openai'], modelId: $modelId));

    Gate::define($needed, fn(NoerdUser $user, string $modelClass): bool => $modelClass !== AiRun::class);
    $this->postJson(zzDecideUrl($proposal, 'approve'), ['record' => []], $this->zzFrame())->assertForbidden();

    Gate::define($needed, fn(): bool => true);
    Gate::define($unrelated, fn(NoerdUser $user, string $modelClass): bool => $modelClass !== AiRun::class);
    $this->postJson(zzDecideUrl($proposal, 'approve'), ['record' => []], $this->zzFrame())->assertOk();
})->with([
    'a new record: create' => [false, AccessHelper::OBJECT_CREATE_GATE, AccessHelper::OBJECT_WRITE_GATE],
    'a stored record: write' => [true, AccessHelper::OBJECT_WRITE_GATE, AccessHelper::OBJECT_CREATE_GATE],
]);

it('reviews a proposal in a dialog form', function (): void {
    writeScreenYaml('zz-agents::zz-run-dialog', ['fields' => [['field' => 'provider', 'label' => 'Zz Dialog Provider', 'type' => 'text']]], 'dialog');
    $proposal = zzProposalReviewedIn(new ReviewForm('zz-agents::zz-run-dialog', AiRun::class, ['provider' => 'openai'], dialog: true));

    $fields = zzReviewFields($this->get(zzReviewUrl($proposal))->assertOk()->inertiaProps('review.detail.form.panels'));

    expect(array_column(array_column($fields, 'field'), 'label'))->toBe(['Zz Dialog Provider']);
});

it('keeps the proposal open and names the reason when applying fails', function (): void {
    $this->zzReviewFixtures(providerRequired: false);
    $proposal = $this->zzProposal($this->tenantId, payload: ['provider' => '']);

    $this->postJson(zzDecideUrl($proposal, 'approve'), ['record' => ['provider' => '']], $this->zzFrame())
        ->assertUnprocessable()
        ->assertJsonPath('message', 'The run proposal carries no provider.');

    expect($proposal->fresh()->status)->toBe(AiConfirmationStatus::Pending)
        ->and($proposal->fresh()->error)->toBe('The run proposal carries no provider.');
});

it('keeps the text of a database error from the person and the proposal, and reports it', function (): void {
    Exceptions::fake();
    $proposal = zzProposalReviewedIn(null, new QueryException('testing', 'update "zz_salaries" set "amount" = 4200', [], new RuntimeException('Zz constraint')));

    $this->postJson(zzDecideUrl($proposal, 'approve'), [], $this->zzFrame())
        ->assertUnprocessable()
        ->assertJsonPath('message', 'The proposal could not be applied.');

    expect($proposal->fresh()->error)->toBe('The proposal could not be applied.');
    Exceptions::assertReported(QueryException::class);
});

it('answers with the status of a refusal the handler throws while applying', function (Throwable $refusal, int $status): void {
    $proposal = zzProposalReviewedIn(null, $refusal);

    $this->postJson(zzDecideUrl($proposal, 'approve'), [], $this->zzFrame())->assertStatus($status);

    expect($proposal->fresh()->status)->toBe(AiConfirmationStatus::Pending);
})->with([
    'not authorized' => [fn() => new AuthorizationException('Zz refused.'), 403],
    'conflict' => [fn() => new ConflictHttpException('Zz conflict.'), 409],
]);

it('approves a proposal without a form as it stands', function (): void {
    $proposal = $this->zzProposal($this->tenantId, ZzOtherScopeHandler::class, ['note' => 'nothing to edit']);

    $this->get(zzReviewUrl($proposal))
        ->assertInertia(fn(Assert $page) => $page
            ->where('review.confirmation.hasForm', false)
            ->where('review.detail', null)
            ->where('review.confirmation.details.0.value', 'nothing to edit'));

    $this->postJson(zzDecideUrl($proposal, 'approve'), [], $this->zzFrame())->assertJson(['redirect' => null]);

    expect($proposal->fresh()->status)->toBe(AiConfirmationStatus::Approved);
});

it('rejects in a frame; as a page it shows the decided proposal without a form', function (): void {
    $framed = $this->zzProposal($this->tenantId);

    $this->postJson(zzDecideUrl($framed, 'reject'), [], $this->zzFrame())->assertJson(['redirect' => null]);

    expect($framed->fresh()->status)->toBe(AiConfirmationStatus::Rejected);

    $page = $this->zzProposal($this->tenantId);

    $this->from(zzReviewUrl($page))->post(zzDecideUrl($page, 'reject'))->assertRedirect(zzReviewUrl($page));

    $this->get(zzReviewUrl($page))
        ->assertInertia(fn(Assert $assert) => $assert
            ->where('review.confirmation.status', 'rejected')
            ->where('review.confirmation.isPending', false)
            ->where('review.detail', null));
});

it('refuses a second decision and says how the first one went', function (): void {
    $proposal = $this->zzProposal($this->tenantId);
    $this->postJson(zzDecideUrl($proposal, 'approve'), ['record' => ['provider' => 'anthropic']], $this->zzFrame())->assertOk();

    foreach (['approve', 'reject'] as $decision) {
        $this->postJson(zzDecideUrl($proposal, $decision), ['record' => ['provider' => 'openai']], $this->zzFrame())
            ->assertUnprocessable()
            ->assertJsonPath('message', 'This proposal has already been decided: Approved');
    }

    expect($proposal->fresh()->status)->toBe(AiConfirmationStatus::Approved)
        ->and(AiRun::query()->count())->toBe(1);
});

it('offers the buttons of the layout the handler runs, keeps its links and drops the other steps', function (): void {
    $response = $this->get(zzReviewUrl($this->zzProposal($this->tenantId, ZzFormActionHandler::class)))->assertOk();

    expect(array_column($response->inertiaProps('review.formActions'), 'name'))->toBe(['zzFillNote', 'zzRefuse'])
        ->and(array_column($response->inertiaProps('review.detail.page.actions'), 'label'))->toBe(['Zz Open route'])
        ->and($this->get(zzReviewUrl($this->zzProposal($this->tenantId)))->inertiaProps('review.formActions'))->toBe([]);
});

it('runs a form action of the handler on the form values without saving anything', function (): void {
    $proposal = $this->zzProposal($this->tenantId, ZzFormActionHandler::class);
    $run = fn(string $action, array $values): TestResponse => $this->postJson(zzDecideUrl($proposal, 'fill'), ['action' => $action, 'values' => $values], $this->zzFrame());

    $run('zzFillNote', ['provider' => 'mistral'])
        ->assertOk()
        ->assertJsonPath('data.note', 'Filled for mistral');
    $run('zzTargetOnly', [])->assertNotFound();
    $run('zzRefuse', [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['provider']);

    expect($proposal->fresh()->status)->toBe(AiConfirmationStatus::Pending)
        ->and($proposal->fresh()->payload)->not->toHaveKey('note');
});

it('points at the proposal to decide first, without blocking', function (): void {
    $subject = $this->zzAiRun($this->tenantId);
    $first = $this->zzProposal($this->tenantId, subject: $subject);
    $dependent = $this->zzProposal($this->tenantId, ZzOtherScopeHandler::class, ['note' => 'depends'], $subject);

    $this->get(zzReviewUrl($dependent))
        ->assertInertia(fn(Assert $page) => $page
            ->where('review.confirmation.prerequisite.label', 'Record run for anthropic')
            ->where('review.confirmation.prerequisite.url', zzReviewUrl($first, absolute: false)));

    $this->postJson(zzDecideUrl($dependent, 'approve'), [], $this->zzFrame())->assertOk();

    expect($dependent->fresh()->status)->toBe(AiConfirmationStatus::Approved);
});

it('drops the notice once the proposal to decide first is decided', function (): void {
    $subject = $this->zzAiRun($this->tenantId);
    $first = $this->zzProposal($this->tenantId, subject: $subject);
    $dependent = $this->zzProposal($this->tenantId, ZzOtherScopeHandler::class, ['note' => 'depends'], $subject);

    app(AiConfirmationService::class)->reject($first, $this->user->id);

    $this->get(zzReviewUrl($dependent))->assertInertia(fn(Assert $page) => $page->where('review.confirmation.prerequisite', null));
});

it('links the record the proposal came from and the result of an approved one', function (): void {
    $subject = $this->zzAiRun($this->tenantId);
    $proposal = $this->zzProposal($this->tenantId, subject: $subject);

    $this->get(zzReviewUrl($proposal))
        ->assertInertia(fn(Assert $page) => $page
            ->where('review.confirmation.subject.label', 'Open run')
            ->where('review.confirmation.subject.url', route('zz.run.detail', ['modelId' => $subject->id], absolute: false))
            ->where('review.confirmation.result', null));

    $this->postJson(zzDecideUrl($proposal, 'approve'), ['record' => ['provider' => 'anthropic']], $this->zzFrame())->assertOk();

    $this->get(zzReviewUrl($proposal))
        ->assertInertia(fn(Assert $page) => $page
            ->where('review.confirmation.result.label', __('Open result'))
            ->where('review.confirmation.result.url', route('zz.run.detail', ['modelId' => $proposal->fresh()->result_id], absolute: false)));
});

it('answers 404 for a proposal of another tenant', function (): void {
    $proposal = $this->zzProposal(NoerdUser::factory()->withExampleTenant()->create()->selected_tenant_id);

    $this->get(zzReviewUrl($proposal))->assertNotFound();
    $this->postJson(zzDecideUrl($proposal, 'approve'), [], $this->zzFrame())->assertNotFound();
    $this->postJson(zzDecideUrl($proposal, 'reject'), [], $this->zzFrame())->assertNotFound();

    expect($proposal->fresh()->status)->toBe(AiConfirmationStatus::Pending);
});
