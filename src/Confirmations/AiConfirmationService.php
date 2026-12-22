<?php

declare(strict_types=1);

namespace Noerd\Agents\Confirmations;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\DB;
use Noerd\Agents\Data\ModalTarget;
use Noerd\Agents\Enums\AiConfirmationStatus;
use Noerd\Agents\Helpers\FailureMessage;
use Noerd\Agents\Models\AiConfirmation;
use Noerd\Agents\Models\AiConfirmationSetting;
use Noerd\Helpers\AccessHelper;
use Noerd\Helpers\NoerdAuth;
use Noerd\Helpers\TenantHelper;
use Noerd\Services\TenantContextService;
use Throwable;

/**
 * Human-in-the-loop for AI proposals; every call names its tenant, since proposals come from headless pipelines.
 */
class AiConfirmationService
{
    public function __construct(private readonly AiConfirmationRegistryService $aiConfirmationRegistryService) {}

    public function requiresConfirmation(int $tenantId, string $type): bool
    {
        return AiConfirmationSetting::requiresConfirmation($tenantId, $type);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function propose(int $tenantId, string $type, ?Model $subject, array $payload): AiConfirmation
    {
        return TenantContextService::run($tenantId, fn(): AiConfirmation => $this->recordProposal($tenantId, $type, $subject, $payload));
    }

    /**
     * Bring `depends_on_id` in line with the handler and return the still-open prerequisite.
     */
    public function syncPrerequisite(AiConfirmation $confirmation): ?AiConfirmation
    {
        if (! $this->aiConfirmationRegistryService->has($confirmation->type)) {
            return null;
        }

        return TenantContextService::run((int) $confirmation->tenant_id, fn(): ?AiConfirmation => $this->syncPrerequisiteInTenant($confirmation));
    }

    /**
     * Apply at once when the tenant does not review this type; the row stays as an audit trail.
     *
     * @param  array<string, mixed>  $payload
     */
    public function proposeOrApply(int $tenantId, string $type, ?Model $subject, array $payload): AiConfirmation
    {
        $confirmation = $this->propose($tenantId, $type, $subject, $payload);

        return $this->requiresConfirmation($tenantId, $type) ? $confirmation : $this->applyUnreviewed($confirmation);
    }

    /**
     * A failing auto-apply returns the open proposal with its error instead of throwing.
     *
     * @param  array<string, mixed>  $payload
     */
    public function proposeOrApplyForReview(int $tenantId, string $type, ?Model $subject, array $payload): AiConfirmation
    {
        $confirmation = $this->propose($tenantId, $type, $subject, $payload);

        if ($this->requiresConfirmation($tenantId, $type)) {
            return $confirmation;
        }

        try {
            return $this->applyUnreviewed($confirmation);
        } catch (Throwable $e) {
            if (FailureMessage::of($e) === null) {
                report($e);
            }

            return $confirmation->refresh();
        }
    }

    /**
     * A proposal that is no longer pending is returned untouched, so a second click cannot apply it twice.
     *
     * @param  array<string, mixed>  $payloadOverrides
     */
    public function approve(AiConfirmation $confirmation, ?int $userId = null, array $payloadOverrides = []): AiConfirmation
    {
        $this->authorizeDecision($confirmation);

        return TenantContextService::run(
            (int) $confirmation->tenant_id,
            fn(): AiConfirmation => $this->applyProposal($confirmation, $userId, $payloadOverrides),
        );
    }

    public function reject(AiConfirmation $confirmation, ?int $userId = null): AiConfirmation
    {
        if (! $confirmation->isPending()) {
            return $confirmation;
        }

        $this->authorizeDecision($confirmation);

        return TenantContextService::run(
            (int) $confirmation->tenant_id,
            fn(): AiConfirmation => DB::transaction(function () use ($confirmation, $userId): AiConfirmation {
                $locked = $this->lockedForDecision($confirmation);

                if (! $locked?->isPending()) {
                    return $locked ?? $confirmation;
                }

                $locked->forceFill([
                    'status' => AiConfirmationStatus::Rejected,
                    'decided_by' => $userId,
                    'decided_at' => now(),
                ])->save();

                $this->releaseDependents($locked);

                return $locked;
            }),
        );
    }

    /**
     * Without a signed-in person (a headless pipeline) the answer is yes.
     */
    public function mayDecide(AiConfirmation $confirmation): bool
    {
        if (NoerdAuth::user() === null) {
            return true;
        }

        if ((int) $confirmation->tenant_id !== (int) TenantHelper::currentTenantId()) {
            return false;
        }

        if (! $this->aiConfirmationRegistryService->has($confirmation->type)) {
            return AccessHelper::canWriteObject(AiConfirmation::class);
        }

        $handler = $this->aiConfirmationRegistryService->handlerFor($confirmation->type);

        return TenantContextService::run((int) $confirmation->tenant_id, function () use ($handler, $confirmation): bool {
            if ($handler instanceof AuthorizesDecision) {
                return $handler->mayDecide($confirmation);
            }

            $form = $handler->reviewForm($confirmation);

            if ($form !== null) {
                return $form->modelId !== null && $form->modelId !== ''
                    ? AccessHelper::canWriteObject($form->modelClass)
                    : AccessHelper::canCreateObject($form->modelClass);
            }

            $subjectClass = $confirmation->subject_type !== null
                ? (Relation::getMorphedModel($confirmation->subject_type) ?? $confirmation->subject_type)
                : AiConfirmation::class;

            return AccessHelper::canWriteObject($subjectClass);
        });
    }

    /**
     * Narrow a query to what the signed-in person may read or decide; without one nothing is narrowed.
     *
     * @param  Builder<AiConfirmation>  $query
     */
    public function visible(Builder $query): Builder
    {
        $user = NoerdAuth::user();

        if ($user === null) {
            return $query;
        }

        $known = array_keys($this->aiConfirmationRegistryService->types());
        $readable = array_values(array_filter($known, $this->mayRead(...)));
        $unread = array_values(array_diff($known, $readable));
        $readsUnknown = AccessHelper::canWriteObject(AiConfirmation::class);

        if ($unread === [] && $readsUnknown) {
            return $query;
        }

        $decidable = $unread === [] ? [] : $query->clone()
            ->pending()
            ->whereIn('type', $unread)
            ->get()
            ->filter($this->mayDecide(...))
            ->modelKeys();

        return $query->where(fn(Builder $visible): Builder => $visible
            ->whereIn('type', $readable)
            ->orWhereIn('id', $decidable)
            ->orWhere('decided_by', $user->getKey())
            ->when($readsUnknown, fn(Builder $unknown): Builder => $unknown->orWhereNotIn('type', $known)));
    }

    /**
     * What waits for the signed-in person, or for the tenant when nobody is signed in.
     */
    public function pendingCount(int $tenantId, ?string $scope = null): int
    {
        return $this->visible(AiConfirmation::ofTenant($tenantId))
            ->when($scope !== null, fn(Builder $query): Builder => $query->inScope($scope))
            ->pending()
            ->count();
    }

    /**
     * @param  string|list<string>|null  $type
     * @return Collection<int, AiConfirmation>
     */
    public function pendingFor(Model $subject, string|array|null $type = null): Collection
    {
        return $this->forSubject($subject, $type)->pending()->get();
    }

    /**
     * @param  string|list<string>  $types
     * @param  class-string<Model>  $subjectClass
     * @param  list<int>  $subjectIds
     * @return Collection<int, AiConfirmation>
     */
    public function pendingBySubject(string|array $types, string $subjectClass, array $subjectIds): Collection
    {
        if ($subjectIds === []) {
            return new Collection();
        }

        return AiConfirmation::acrossTenants()
            ->pending()
            ->whereIn('type', (array) $types)
            ->where('subject_type', (new $subjectClass())->getMorphClass())
            ->whereIn('subject_id', $subjectIds)
            ->orderBy('id')
            ->get()
            ->keyBy(fn(AiConfirmation $confirmation): int => (int) $confirmation->subject_id);
    }

    public function targetFor(AiConfirmation $confirmation): ?ModalTarget
    {
        if ($confirmation->isPending()) {
            return $this->reviewTargetFor($confirmation);
        }

        if ($confirmation->status !== AiConfirmationStatus::Approved || ! $this->aiConfirmationRegistryService->has($confirmation->type)) {
            return null;
        }

        return $this->aiConfirmationRegistryService->handlerFor($confirmation->type)->resultTarget($confirmation);
    }

    /**
     * The page that shows the proposal, open or decided.
     */
    public function reviewTargetFor(AiConfirmation $confirmation): ModalTarget
    {
        $handler = $this->aiConfirmationRegistryService->has($confirmation->type) ? $this->aiConfirmationRegistryService->handlerFor($confirmation->type) : null;

        return $handler instanceof HasOwnReviewScreen
            ? $handler->reviewTarget($confirmation)
            : ModalTarget::review($confirmation->getKey());
    }

    private function mayRead(string $type): bool
    {
        $models = $this->aiConfirmationRegistryService->handlerFor($type)::shownModels();

        return $models !== [] && array_all($models, fn(string $modelClass): bool => AccessHelper::canReadObject($modelClass));
    }

    private function applyUnreviewed(AiConfirmation $confirmation): AiConfirmation
    {
        $this->authorizeDecision($confirmation);

        return TenantContextService::run(
            (int) $confirmation->tenant_id,
            fn(): AiConfirmation => $this->applyProposal($confirmation, null, [], unreviewed: true),
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function recordProposal(int $tenantId, string $type, ?Model $subject, array $payload): AiConfirmation
    {
        $handler = $this->aiConfirmationRegistryService->handlerFor($type);

        $confirmation = AiConfirmation::create([
            'tenant_id' => $tenantId,
            'type' => $type,
            'scope' => $handler::scope(),
            'status' => AiConfirmationStatus::Pending,
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
            'payload' => $payload,
            'summary' => mb_substr($handler->summarize($payload, $subject), 0, 255),
        ]);

        // A failing lookup must not cost a headless pipeline the proposal it just spent an AI call on.
        try {
            $this->syncPrerequisite($confirmation);
        } catch (Throwable $e) {
            report($e);
        }

        return $confirmation;
    }

    private function syncPrerequisiteInTenant(AiConfirmation $confirmation): ?AiConfirmation
    {
        $prerequisite = $this->aiConfirmationRegistryService->handlerFor($confirmation->type)->prerequisite($confirmation);

        if (! $prerequisite?->isPending()
            || $prerequisite->getKey() === $confirmation->getKey()
            || $prerequisite->tenant_id !== $confirmation->tenant_id) {
            $prerequisite = null;
        }

        if ($confirmation->depends_on_id !== $prerequisite?->getKey()) {
            $confirmation->forceFill(['depends_on_id' => $prerequisite?->getKey()])->save();
        }

        return $prerequisite;
    }

    /**
     * @param  array<string, mixed>  $payloadOverrides
     */
    private function applyProposal(AiConfirmation $confirmation, ?int $userId, array $payloadOverrides, bool $unreviewed = false): AiConfirmation
    {
        try {
            return DB::transaction(function () use ($confirmation, $userId, $payloadOverrides, $unreviewed): AiConfirmation {
                $locked = $this->lockedForDecision($confirmation);

                if (! $locked?->isPending()) {
                    return $locked ?? $confirmation;
                }

                $locked->forceFill([
                    'payload' => array_merge($locked->payload ?? [], $payloadOverrides),
                    'decided_by' => $userId,
                    'auto_applied' => $unreviewed,
                ]);

                $result = $this->aiConfirmationRegistryService->handlerFor($locked->type)->apply($locked);

                $locked->forceFill([
                    'status' => AiConfirmationStatus::Approved,
                    'result_type' => $result?->getMorphClass(),
                    'result_id' => $result?->getKey(),
                    'decided_at' => now(),
                    'error' => null,
                ])->save();

                $this->releaseDependents($locked);

                return $locked;
            });
        } catch (Throwable $e) {
            $this->recordError($confirmation, FailureMessage::of($e) ?? __('The proposal could not be applied.'));

            throw $e;
        }
    }

    /**
     * The stored state decides, never the loaded one: somebody else may have decided meanwhile.
     */
    private function lockedForDecision(AiConfirmation $confirmation): ?AiConfirmation
    {
        return AiConfirmation::acrossTenants()->lockForUpdate()->find($confirmation->id);
    }

    /**
     * Inside a caller's transaction the reason is written again once that one rolls back too.
     */
    private function recordError(AiConfirmation $confirmation, string $message): void
    {
        $write = fn() => AiConfirmation::acrossTenants()->whereKey($confirmation->id)->update([
            'error' => mb_substr($message, 0, 2000),
        ]);

        $write();

        if (DB::transactionLevel() > 0) {
            DB::afterRollBack($write);
        }
    }

    /**
     * @throws AuthorizationException
     */
    private function authorizeDecision(AiConfirmation $confirmation): void
    {
        if (! $this->mayDecide($confirmation)) {
            throw new AuthorizationException(__('You may not decide this proposal.'));
        }
    }

    /**
     * Runs inside the transaction of the decision, so a failing handler keeps the dependents blocked.
     */
    private function releaseDependents(AiConfirmation $decided): void
    {
        AiConfirmation::acrossTenants()
            ->where('depends_on_id', $decided->getKey())
            ->update(['depends_on_id' => null]);
    }

    /**
     * @param  string|list<string>|null  $type
     */
    private function forSubject(Model $subject, string|array|null $type)
    {
        return AiConfirmation::acrossTenants()
            ->where('subject_type', $subject->getMorphClass())
            ->where('subject_id', $subject->getKey())
            ->when($type !== null, fn($query) => $query->whereIn('type', (array) $type))
            ->orderBy('id');
    }
}
