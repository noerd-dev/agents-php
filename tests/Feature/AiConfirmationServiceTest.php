<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Exceptions;
use Noerd\Agents\Confirmations\AiConfirmationRegistryService;
use Noerd\Agents\Confirmations\AiConfirmationService;
use Noerd\Agents\Enums\AiConfirmationStatus;
use Noerd\Agents\Models\AiConfirmation;
use Noerd\Agents\Models\AiConfirmationSetting;
use Noerd\Agents\Models\AiRun;
use Noerd\Agents\Tests\Concerns\CreatesAiRuns;
use Noerd\Agents\Tests\Fixtures\ZzGivenFormHandler;
use Noerd\Agents\Tests\Fixtures\ZzOtherScopeHandler;
use Noerd\Agents\Tests\Fixtures\ZzOwnScreenHandler;
use Noerd\Agents\Tests\Fixtures\ZzRunHandler;
use Noerd\Agents\Tests\TestCase;
use Noerd\Models\NoerdTenant;
use Noerd\Models\NoerdUser;

uses(TestCase::class, RefreshDatabase::class, CreatesAiRuns::class);

/**
 * How many runs the approved proposals of a provider recorded, in any tenant.
 */
function zzRunsOf(string $provider): int
{
    return AiRun::query()->acrossTenants()->where('provider', $provider)->count();
}

beforeEach(function (): void {
    $this->user = NoerdUser::factory()->withExampleTenant()->create();
    $this->tenantId = $this->user->selected_tenant_id;

    $aiConfirmationRegistryService = app(AiConfirmationRegistryService::class);
    $aiConfirmationRegistryService->register(ZzRunHandler::class);
    $aiConfirmationRegistryService->register(ZzOtherScopeHandler::class);

    $this->aiConfirmationService = app(AiConfirmationService::class);
    $this->subject = $this->zzAiRun($this->tenantId);
});

it('lists the registered types with their labels, per scope on request', function (): void {
    $aiConfirmationRegistryService = app(AiConfirmationRegistryService::class);

    expect($aiConfirmationRegistryService->types())->toMatchArray([ZzRunHandler::type() => 'Record run', ZzOtherScopeHandler::type() => 'Other action'])
        ->and($aiConfirmationRegistryService->types('zz'))->toBe([ZzRunHandler::type() => 'Record run'])
        ->and($aiConfirmationRegistryService->types('zz2'))->toBe([ZzOtherScopeHandler::type() => 'Other action']);
});

it('records a proposal with the handler summary, scope and subject', function (): void {
    $confirmation = $this->aiConfirmationService->propose($this->tenantId, ZzRunHandler::type(), $this->subject, ['provider' => 'anthropic']);

    expect($confirmation->status)->toBe(AiConfirmationStatus::Pending)
        ->and($confirmation->tenant_id)->toBe($this->tenantId)
        ->and($confirmation->scope)->toBe('zz')
        ->and($confirmation->summary)->toBe('Record run for anthropic')
        ->and($confirmation->subject()->ofTenant($this->tenantId)->sole()->is($this->subject))->toBeTrue()
        ->and($this->aiConfirmationService->pendingFor($this->subject, ZzRunHandler::type())->pluck('id')->all())->toBe([$confirmation->id]);
});

it('cuts a summary to the length of its column', function (): void {
    $confirmation = $this->aiConfirmationService->propose($this->tenantId, ZzRunHandler::type(), null, ['provider' => str_repeat('ü', 400)]);

    expect(mb_strlen($confirmation->fresh()->summary))->toBe(255);
});

it('refuses to propose or look up a type nobody registered', function (): void {
    expect(fn() => $this->aiConfirmationService->propose($this->tenantId, 'zz_unknown', null, []))->toThrow(InvalidArgumentException::class)
        ->and(fn() => app(AiConfirmationRegistryService::class)->handlerFor('zz_unknown'))->toThrow(InvalidArgumentException::class)
        ->and(AiConfirmation::query()->acrossTenants()->count())->toBe(0);
});

it('counts open proposals per tenant and per scope', function (): void {
    $this->aiConfirmationService->propose($this->tenantId, ZzRunHandler::type(), null, ['provider' => 'a']);
    $this->aiConfirmationService->propose($this->tenantId, ZzOtherScopeHandler::type(), null, ['note' => 'b']);
    $this->aiConfirmationService->propose(NoerdTenant::factory()->create()->id, ZzRunHandler::type(), null, ['provider' => 'c']);

    expect($this->aiConfirmationService->pendingCount($this->tenantId))->toBe(2)
        ->and($this->aiConfirmationService->pendingCount($this->tenantId, 'zz'))->toBe(1)
        ->and($this->aiConfirmationService->pendingCount($this->tenantId, 'zz2'))->toBe(1)
        ->and($this->aiConfirmationService->pendingCount($this->tenantId, 'nothing'))->toBe(0);
});

it('applies an approved proposal and records the result', function (): void {
    $this->freezeSecond();
    $confirmation = $this->aiConfirmationService->propose($this->tenantId, ZzRunHandler::type(), $this->subject, ['provider' => 'openai']);

    $approved = $this->aiConfirmationService->approve($confirmation, $this->user->id, ['provider' => 'anthropic']);

    $run = AiRun::query()->acrossTenants()->where('provider', 'anthropic')->sole();
    expect($approved->status)->toBe(AiConfirmationStatus::Approved)
        ->and($approved->result()->ofTenant($this->tenantId)->sole()->is($run))->toBeTrue()
        ->and($approved->payload['provider'])->toBe('anthropic')
        ->and($run->noerd_user_id)->toBe($this->user->id)
        ->and($approved->decided_by)->toBe($this->user->id)
        ->and($approved->decided_at->equalTo(now()))->toBeTrue();
});

it('leaves an approved proposal as it is when it is decided a second time', function (): void {
    $confirmation = $this->aiConfirmationService->propose($this->tenantId, ZzRunHandler::type(), null, ['provider' => 'anthropic']);
    $stale = $confirmation->fresh();

    $this->aiConfirmationService->approve($confirmation);

    expect($this->aiConfirmationService->approve($stale)->status)->toBe(AiConfirmationStatus::Approved)
        ->and($this->aiConfirmationService->reject($stale)->status)->toBe(AiConfirmationStatus::Approved)
        ->and($confirmation->fresh()->status)->toBe(AiConfirmationStatus::Approved)
        ->and($confirmation->fresh()->result_id)->not->toBeNull()
        ->and(zzRunsOf('anthropic'))->toBe(1);
});

it('rejects a proposal without applying it', function (): void {
    $confirmation = $this->aiConfirmationService->propose($this->tenantId, ZzRunHandler::type(), null, ['provider' => 'anthropic']);

    $this->aiConfirmationService->reject($confirmation, $this->user->id);

    expect($confirmation->fresh()->status)->toBe(AiConfirmationStatus::Rejected)
        ->and($confirmation->fresh()->decided_by)->toBe($this->user->id)
        ->and($this->aiConfirmationService->approve($confirmation->fresh())->status)->toBe(AiConfirmationStatus::Rejected)
        ->and(zzRunsOf('anthropic'))->toBe(0);
});

it('keeps a proposal open with the error when the handler fails', function (): void {
    $confirmation = $this->aiConfirmationService->propose($this->tenantId, ZzRunHandler::type(), null, ['provider' => '']);

    expect(fn() => $this->aiConfirmationService->approve($confirmation))->toThrow(InvalidArgumentException::class)
        ->and($confirmation->fresh()->status)->toBe(AiConfirmationStatus::Pending)
        ->and($confirmation->fresh()->error)->toBe('The run proposal carries no provider.');
});

it('applies a proposal at once, without a person, when the tenant switched the review off', function (): void {
    AiConfirmationSetting::set($this->tenantId, ZzRunHandler::type(), false);

    $confirmation = $this->aiConfirmationService->proposeOrApply($this->tenantId, ZzRunHandler::type(), null, ['provider' => 'anthropic']);

    expect($confirmation->status)->toBe(AiConfirmationStatus::Approved)
        ->and($confirmation->auto_applied)->toBeTrue()
        ->and($confirmation->decided_by)->toBeNull()
        ->and(zzRunsOf('anthropic'))->toBe(1)
        ->and($this->aiConfirmationService->requiresConfirmation($this->tenantId, ZzRunHandler::type()))->toBeFalse()
        ->and($this->aiConfirmationService->requiresConfirmation($this->tenantId, ZzOtherScopeHandler::type()))->toBeTrue();
});

it('waits for a review by default, whatever another tenant switched off', function (): void {
    AiConfirmationSetting::set(NoerdTenant::factory()->create()->id, ZzRunHandler::type(), false);

    $confirmation = $this->aiConfirmationService->proposeOrApply($this->tenantId, ZzRunHandler::type(), null, ['provider' => 'anthropic']);

    expect($confirmation->status)->toBe(AiConfirmationStatus::Pending)
        ->and(zzRunsOf('anthropic'))->toBe(0);
});

it('keeps one setting per tenant and type when the review is switched off and on', function (): void {
    AiConfirmationSetting::set($this->tenantId, ZzRunHandler::type(), false);
    AiConfirmationSetting::set($this->tenantId, ZzRunHandler::type(), true);

    expect(AiConfirmationSetting::requiresConfirmation($this->tenantId, ZzRunHandler::type()))->toBeTrue()
        ->and(AiConfirmationSetting::query()->ofTenant($this->tenantId)->count())->toBe(1);
});

it('keeps a proposal open with its error when applying it at once fails for a person', function (): void {
    AiConfirmationSetting::set($this->tenantId, ZzRunHandler::type(), false);

    $applied = $this->aiConfirmationService->proposeOrApplyForReview($this->tenantId, ZzRunHandler::type(), $this->subject, ['provider' => 'a']);
    $failed = $this->aiConfirmationService->proposeOrApplyForReview($this->tenantId, ZzRunHandler::type(), $this->subject, ['provider' => '']);

    expect($applied->status)->toBe(AiConfirmationStatus::Approved)
        ->and($applied->wasAppliedAutomatically())->toBeTrue()
        ->and($failed->isPending())->toBeTrue()
        ->and($failed->wasAppliedAutomatically())->toBeFalse()
        ->and($failed->error)->toBe('The run proposal carries no provider.');
});

it('reports a technical failure it hides from the person who started the proposal', function (): void {
    Exceptions::fake();
    AiConfirmationSetting::set($this->tenantId, ZzGivenFormHandler::type(), false);
    app(AiConfirmationRegistryService::class)->register(ZzGivenFormHandler::class);
    app()->instance(ZzGivenFormHandler::class, new ZzGivenFormHandler(null, new TypeError('Zz in /srv/zz/File.php')));

    $confirmation = $this->aiConfirmationService->proposeOrApplyForReview($this->tenantId, ZzGivenFormHandler::type(), null, []);

    expect($confirmation->status)->toBe(AiConfirmationStatus::Pending)
        ->and($confirmation->error)->toBe('The proposal could not be applied.');
    Exceptions::assertReported(TypeError::class);
});

it('names a person, not the machine, once a failed automatic proposal is approved by hand', function (): void {
    AiConfirmationSetting::set($this->tenantId, ZzRunHandler::type(), false);
    $failed = $this->aiConfirmationService->proposeOrApplyForReview($this->tenantId, ZzRunHandler::type(), $this->subject, ['provider' => '']);

    $approved = $this->aiConfirmationService->approve($failed, $this->user->id, ['provider' => 'anthropic']);

    expect($approved->status)->toBe(AiConfirmationStatus::Approved)
        ->and($approved->wasAppliedAutomatically())->toBeFalse()
        ->and($approved->decided_by)->toBe($this->user->id);
});

it('tells which records of a page have an open proposal', function (): void {
    $other = $this->zzAiRun($this->tenantId);
    $decided = $this->zzAiRun($this->tenantId);
    $this->aiConfirmationService->propose($this->tenantId, ZzRunHandler::type(), $this->subject, ['provider' => 'a']);
    $this->aiConfirmationService->propose($this->tenantId, ZzOtherScopeHandler::type(), $other, ['note' => 'b']);
    $this->aiConfirmationService->reject($this->aiConfirmationService->propose($this->tenantId, ZzRunHandler::type(), $decided, ['provider' => 'c']));
    $ids = [$this->subject->id, $other->id, $decided->id];
    $types = [ZzRunHandler::type(), ZzOtherScopeHandler::type()];

    expect($this->aiConfirmationService->pendingBySubject(ZzRunHandler::type(), AiRun::class, $ids)->keys()->all())->toBe([$this->subject->id])
        ->and($this->aiConfirmationService->pendingBySubject($types, AiRun::class, $ids)->keys()->all())->toEqualCanonicalizing([$this->subject->id, $other->id])
        ->and($this->aiConfirmationService->pendingBySubject(ZzRunHandler::type(), AiRun::class, []))->toBeEmpty()
        ->and($this->aiConfirmationService->pendingFor($other, $types))->toHaveCount(1);
});

it('sends a person to the review of an open proposal and to the result of an applied one', function (): void {
    $open = $this->aiConfirmationService->propose($this->tenantId, ZzRunHandler::type(), $this->subject, ['provider' => 'a']);
    $applied = $this->aiConfirmationService->approve($this->aiConfirmationService->propose($this->tenantId, ZzRunHandler::type(), $this->subject, ['provider' => 'b']), $this->user->id);
    $rejected = $this->aiConfirmationService->reject($this->aiConfirmationService->propose($this->tenantId, ZzRunHandler::type(), $this->subject, ['provider' => 'c']));

    $review = $this->aiConfirmationService->targetFor($open);
    $result = $this->aiConfirmationService->targetFor($applied);

    expect($review->route)->toBe('noerd-agents.ai-confirmations.edit')
        ->and($review->arguments)->toBe(['modelId' => $open->id])
        ->and($result->route)->toBe('zz.run.detail')
        ->and($result->arguments)->toBe(['modelId' => $applied->result_id])
        ->and($this->aiConfirmationService->targetFor($rejected))->toBeNull();
});

it('sends a person to the review screen a handler names for its open proposals', function (): void {
    app(AiConfirmationRegistryService::class)->register(ZzOwnScreenHandler::class);

    $open = $this->aiConfirmationService->propose($this->tenantId, ZzOwnScreenHandler::type(), $this->subject, ['provider' => 'a']);
    $review = $this->aiConfirmationService->targetFor($open);

    expect($review->route)->toBe('zz.run-review')
        ->and($review->arguments)->toBe(['modelId' => $open->id])
        ->and($this->aiConfirmationService->targetFor($this->aiConfirmationService->approve($open, $this->user->id))->route)->toBe('zz.run.detail');
});

describe('a proposal to decide first', function (): void {
    beforeEach(function (): void {
        $this->proposePair = fn(string $provider = 'anthropic'): array => [
            $this->aiConfirmationService->propose($this->tenantId, ZzRunHandler::type(), $this->subject, ['provider' => $provider]),
            $this->aiConfirmationService->propose($this->tenantId, ZzOtherScopeHandler::type(), $this->subject, ['note' => 'waits']),
        ];
    });

    it('is recorded on the proposal that waits for it', function (): void {
        [$prerequisite, $dependent] = ($this->proposePair)();

        expect($dependent->fresh()->depends_on_id)->toBe($prerequisite->id)
            ->and($prerequisite->fresh()->depends_on_id)->toBeNull();
    });

    it('is empty when the handler names none', function (): void {
        $alone = $this->aiConfirmationService->propose($this->tenantId, ZzOtherScopeHandler::type(), $this->subject, ['note' => 'alone']);

        expect($alone->fresh()->depends_on_id)->toBeNull();
    });

    it('frees the proposals waiting for it once it is decided', function (string $decision): void {
        [$prerequisite, $dependent] = ($this->proposePair)();

        $this->aiConfirmationService->{$decision}($prerequisite, $this->user->id);

        expect($dependent->fresh()->depends_on_id)->toBeNull()
            ->and($dependent->fresh()->status)->toBe(AiConfirmationStatus::Pending);
    })->with(['approve', 'reject']);

    it('keeps the proposals waiting for it blocked when applying it fails', function (): void {
        [$prerequisite, $dependent] = ($this->proposePair)('');

        expect(fn() => $this->aiConfirmationService->approve($prerequisite, $this->user->id))->toThrow(InvalidArgumentException::class)
            ->and($dependent->fresh()->depends_on_id)->toBe($prerequisite->id)
            ->and($prerequisite->fresh()->status)->toBe(AiConfirmationStatus::Pending);
    });

    it('is corrected on a proposal whose stored link differs from the answer of the handler', function (): void {
        [$prerequisite, $dependent] = ($this->proposePair)();
        $dependent->forceFill(['depends_on_id' => null])->save();

        expect($this->aiConfirmationService->syncPrerequisite($dependent)?->id)->toBe($prerequisite->id)
            ->and($dependent->fresh()->depends_on_id)->toBe($prerequisite->id);

        $this->aiConfirmationService->reject($prerequisite, $this->user->id);
        $dependent->forceFill(['depends_on_id' => $prerequisite->id])->save();

        expect($this->aiConfirmationService->syncPrerequisite($dependent))->toBeNull()
            ->and($dependent->fresh()->depends_on_id)->toBeNull();
    });
});
