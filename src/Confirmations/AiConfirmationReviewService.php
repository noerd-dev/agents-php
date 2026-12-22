<?php

declare(strict_types=1);

namespace Noerd\Agents\Confirmations;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Noerd\Agents\Data\ModalTarget;
use Noerd\Agents\Data\ReviewDocument;
use Noerd\Agents\Data\ReviewForm;
use Noerd\Agents\Enums\AiConfirmationStatus;
use Noerd\Agents\Helpers\FailureMessage;
use Noerd\Agents\Models\AiConfirmation;
use Noerd\Helpers\AccessHelper;
use Noerd\Helpers\LayoutFields;
use Noerd\Helpers\NoerdAuth;
use Noerd\Helpers\StaticConfigHelper;
use Noerd\Layout\FieldNames;
use Noerd\Layout\FieldRules;
use Noerd\Layout\FieldVisibility;
use Noerd\Presenters\DetailPresenter;
use Noerd\Presenters\FormPresenter;
use Noerd\Resources\Field;
use Noerd\Resources\Resource;
use Noerd\Resources\ResourceRefusedException;
use Noerd\Resources\ResourceRegistry;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * The review page of one proposal: the target's detail YAML rendered as its form, never the target's page.
 */
final class AiConfirmationReviewService
{
    public function __construct(
        private readonly AiConfirmationService $aiConfirmationService,
        private readonly AiConfirmationRegistryService $aiConfirmationRegistryService,
        private readonly FormPresenter $forms,
        private readonly DetailPresenter $details,
        private readonly ResourceRegistry $resources,
    ) {}

    /**
     * @param  array{approve: string, reject: string}  $urls
     * @return array<string, mixed>
     */
    public function present(AiConfirmation $confirmation, array $urls): array
    {
        $handler = $this->handlerFor($confirmation);
        $pending = $confirmation->isPending();
        $mayDecide = $pending && $this->aiConfirmationService->mayDecide($confirmation);
        $prerequisite = $pending && $handler ? $this->aiConfirmationService->syncPrerequisite($confirmation) : null;
        $showsPrerequisite = $prerequisite !== null && $this->aiConfirmationService->visible(AiConfirmation::query())->whereKey($prerequisite->getKey())->exists();
        $form = $pending ? $this->readableForm($handler, $confirmation) : null;
        $subject = $handler?->subjectTarget($confirmation);
        $result = $confirmation->status === AiConfirmationStatus::Approved ? $handler?->resultTarget($confirmation) : null;

        $props = [
            'confirmation' => [
                'id' => $confirmation->getKey(),
                'typeLabel' => $handler?->label() ?? $confirmation->type,
                'status' => $confirmation->status->value,
                'statusLabel' => $this->statusLabel($confirmation),
                'isPending' => $pending,
                'mayDecide' => $mayDecide,
                // Without its handler (the module is not installed) a proposal can only be rejected.
                'canApprove' => $mayDecide && $handler !== null,
                'summary' => $handler?->summarize($confirmation->payload ?? [], $confirmation->subjectRecord()) ?? $confirmation->summary,
                'error' => $confirmation->error,
                'details' => $this->pairs($handler?->describe($confirmation) ?? []),
                'hasForm' => $form instanceof ReviewForm,
                'info' => $form instanceof ReviewForm ? $this->pairs($form->info, translate: true) : [],
                'documents' => $form instanceof ReviewForm
                    ? array_map(fn(ReviewDocument $document): array => $document->toArray(), $form->documents)
                    : [],
                'prerequisite' => ! $showsPrerequisite ? null : [
                    'label' => $this->handlerFor($prerequisite)?->summarize($prerequisite->payload ?? [], $prerequisite->subjectRecord()) ?? $prerequisite->summary,
                    'url' => $this->aiConfirmationService->targetFor($prerequisite)?->url(),
                ],
                'subject' => $this->link($subject, __('Open source')),
                'result' => $this->link($result, __('Open result')),
            ],
            'detail' => null,
            'formActions' => [],
            'urls' => ['approve' => $urls['approve'], 'reject' => $urls['reject']],
        ];

        if (! $form instanceof ReviewForm || $handler === null) {
            return $props;
        }

        $layout = $this->layout($form);
        $previous = $this->currentValues($form);
        $values = $this->seedLayoutKeys($layout, array_replace($previous, $form->values));

        $detail = $this->forms->present(
            'ai-confirmation-' . $confirmation->getKey(),
            $this->markProposedFields($layout, $form, $previous),
            $values,
            $urls['approve'],
            $mayDecide,
        );
        $detail['record'] = $this->shownValues($layout, $form, $detail['record']);
        $detail['page']['modelId'] = null;
        $detail['page']['actions'] = $this->details->actions($layout, $form->modelId, $values);
        $detail['form']['tabs'] = $this->details->tabs(['tabs' => $this->panelTabs($layout)], $form->modelId, $values);
        $detail['form']['panels'] = $this->withRelationTitles($detail['form']['panels'], $form->relationTitles);

        $props['detail'] = $detail;
        $props['formActions'] = $mayDecide ? $this->formActions($handler) : [];

        return $props;
    }

    /**
     * The values the review form shows, for a client without the page; null for a proposal without a form.
     *
     * @return array<string, mixed>|null
     */
    public function formValues(AiConfirmation $confirmation): ?array
    {
        $form = $confirmation->isPending() ? $this->readableForm($this->handlerFor($confirmation), $confirmation) : null;

        if ($form === null) {
            return null;
        }

        return $this->shownValues($this->layout($form), $form, array_replace($this->currentValues($form), $form->values));
    }

    /**
     * @return array<string, string>
     */
    public function facts(AiConfirmation $confirmation): array
    {
        $handler = $this->handlerFor($confirmation);
        $form = $confirmation->isPending() ? $this->readableForm($handler, $confirmation) : null;

        return array_column([
            ...$this->pairs($handler?->describe($confirmation) ?? []),
            ...$this->pairs($form->info ?? [], translate: true),
        ], 'value', 'label');
    }

    /**
     * A proposal decided meanwhile is refused, so nobody is told that their decision counted.
     *
     * @param  array<string, mixed>  $record
     *
     * @throws ValidationException
     * @throws ResourceRefusedException
     */
    public function approve(AiConfirmation $confirmation, array $record): void
    {
        $this->assertOpen($confirmation);
        $this->authorize($confirmation);
        $handler = $this->handlerFor($confirmation);

        if ($handler === null) {
            throw new ResourceRefusedException(__('The module of this proposal is not installed: it can only be rejected.'));
        }

        $form = $handler->reviewForm($confirmation);
        $overrides = [];

        if ($form instanceof ReviewForm) {
            $layout = $this->layout($form);
            $values = $this->reviewedForm($layout, $form, $record);
            $this->validate($layout, $values);
            $overrides = $handler->reviewedValues($values);
        }

        try {
            $decided = $this->aiConfirmationService->approve($confirmation, NoerdAuth::id(), $overrides);
        } catch (AuthorizationException|HttpExceptionInterface $refused) {
            throw $refused;
        } catch (Throwable $failure) {
            $message = FailureMessage::of($failure);

            if ($message === null) {
                report($failure);
            }

            throw new ResourceRefusedException($message ?? __('The proposal could not be applied.'));
        }

        $this->assertDecidedNow($decided);
    }

    /**
     * @throws ResourceRefusedException
     */
    public function reject(AiConfirmation $confirmation): void
    {
        $this->assertOpen($confirmation);
        $this->authorize($confirmation);
        $this->assertDecidedNow($this->aiConfirmationService->reject($confirmation, NoerdAuth::id()));
    }

    /**
     * Runs a button of the target's YAML through the handler; it fills the form and saves nothing.
     *
     * @param  array<string, mixed>  $record
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public function runFormAction(AiConfirmation $confirmation, string $action, array $record): array
    {
        abort_unless($confirmation->isPending(), 404);
        $this->authorize($confirmation);

        $handler = $this->handlerFor($confirmation);
        $form = $this->readableForm($handler, $confirmation);

        abort_unless(
            $handler instanceof HasReviewFormActions && $form instanceof ReviewForm && array_key_exists($action, $handler->reviewFormActions()),
            404,
        );

        return $handler->runReviewFormAction($action, $this->reviewedForm($this->layout($form), $form, $record), $confirmation);
    }

    private function authorize(AiConfirmation $confirmation): void
    {
        abort_unless($this->aiConfirmationService->mayDecide($confirmation), 403);
    }

    /**
     * @throws ResourceRefusedException
     */
    private function assertOpen(AiConfirmation $confirmation): void
    {
        if (! $confirmation->isPending()) {
            throw new ResourceRefusedException(__('This proposal has already been decided: :status', ['status' => $this->statusLabel($confirmation)]));
        }
    }

    /**
     * The service hands a proposal somebody else decided first back untouched.
     *
     * @throws ResourceRefusedException
     */
    private function assertDecidedNow(AiConfirmation $decided): void
    {
        if (! $decided->wasChanged('status')) {
            $this->assertOpen($decided);
        }
    }

    private function statusLabel(AiConfirmation $confirmation): string
    {
        return $confirmation->wasAppliedAutomatically() ? __('Applied automatically') : __(ucfirst($confirmation->status->value));
    }

    /**
     * A form filled with a stored record is shown only to who may read that record.
     */
    private function readableForm(?AiConfirmationHandler $handler, AiConfirmation $confirmation): ?ReviewForm
    {
        $form = $handler?->reviewForm($confirmation);

        if ($form === null || $form->modelId === null || $form->modelId === '') {
            return $form;
        }

        return AccessHelper::canReadObject($form->modelClass) ? $form : null;
    }

    /**
     * @param  array<string, mixed>  $layout
     * @return array<int, mixed>
     */
    private function fieldsOf(array $layout): array
    {
        return is_array($layout['fields'] ?? null) ? $layout['fields'] : [];
    }

    /**
     * Loaded with the target's model, so its layout override and custom attributes apply.
     *
     * @return array<string, mixed>
     */
    private function layout(ReviewForm $form): array
    {
        $layout = $form->dialog
            ? StaticConfigHelper::getDialogFields($form->yaml)
            : StaticConfigHelper::getComponentFields($form->yaml, $form->modelClass);

        // Quick-create hides the proposed values: a reviewer must never confirm what they cannot see.
        $layout['quickCreate'] = false;

        return $layout;
    }

    /**
     * Only the fields the form offers to write, never a key the browser adds; a secret left empty stays as stored.
     *
     * @param  array<string, mixed>  $layout
     * @param  array<string, mixed>  $record
     * @return array<string, mixed>
     */
    private function reviewedForm(array $layout, ReviewForm $form, array $record): array
    {
        $values = $this->seedLayoutKeys($layout, array_replace($this->currentValues($form), $form->values));

        $secrets = $this->storedSecrets($layout, $form);

        foreach ($this->details->writableFields($this->fieldsOf($layout)) as $name) {
            if (Arr::has($record, $name) && ! (in_array($name, $secrets, true) && blank(data_get($record, $name)))) {
                data_set($values, $name, data_get($record, $name));
            }
        }

        return $values;
    }

    /**
     * @param  array<string, mixed>  $layout
     * @param  array<string, mixed>  $values
     *
     * @throws ValidationException
     */
    private function validate(array $layout, array $values): void
    {
        $rules = [];
        $labels = [];

        LayoutFields::walk($this->fieldsOf($layout), function (array $field) use (&$rules, &$labels, $values): void {
            $name = FieldNames::of($field);

            if ($name === null || ! FieldVisibility::visibleOn($field, $values)) {
                return;
            }

            $rules[$name] = FieldRules::for($field);
            $labels[$name] = __((string) ($field['label'] ?? $name));
        });

        $validator = Validator::make($values, array_filter($rules), attributes: array_filter($labels));

        if ($validator->fails()) {
            $failed = collect($validator->failed());
            $missing = $failed->filter(fn(array $rules): bool => array_filter(array_keys($rules), fn(string $rule): bool => str_starts_with($rule, 'Required')) !== []);
            $named = fn(Collection $fields): string => $fields->keys()->map(fn(string $key): string => $labels[$key] ?? $key)->implode(', ');

            throw ValidationException::withMessages([
                ...$validator->errors()->toArray(),
                'review' => $missing->isNotEmpty()
                    ? __('Not saved — these fields are still missing: :fields', ['fields' => $named($missing)])
                    : __('Not saved — please check these fields: :fields', ['fields' => $named($failed)]),
            ]);
        }
    }

    /**
     * Only the fields of the form, a stored secret empty.
     *
     * @param  array<string, mixed>  $layout
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private function shownValues(array $layout, ReviewForm $form, array $values): array
    {
        $secrets = $this->storedSecrets($layout, $form);
        $shown = [];

        LayoutFields::walk($this->fieldsOf($layout), function (array $field) use ($values, $secrets, &$shown): void {
            $name = FieldNames::of($field);

            if ($name !== null) {
                data_set($shown, $name, in_array($name, $secrets, true) ? null : data_get($values, $name));
            }
        });

        return $shown;
    }

    /**
     * The password and write-only fields the proposal itself does not fill.
     *
     * @param  array<string, mixed>  $layout
     * @return list<string>
     */
    private function storedSecrets(array $layout, ReviewForm $form): array
    {
        $writeOnly = array_map(
            fn(Field $field): string => $field->name,
            array_filter(array_merge(...array_map(fn(Resource $resource): array => array_values($resource->fields()), $this->resources->claimsOf($form->modelClass))), fn(Field $field): bool => $field->isWriteOnly()),
        );
        $secrets = [];

        LayoutFields::walk($this->fieldsOf($layout), function (array $field) use ($form, $writeOnly, &$secrets): void {
            $name = FieldNames::of($field);

            if ($name !== null && ! Arr::has($form->values, $name) && (($field['type'] ?? null) === 'password' || in_array($name, $writeOnly, true))) {
                $secrets[] = $name;
            }
        });

        return $secrets;
    }

    /**
     * A relation form binds nested, so the parent array has to exist first.
     *
     * @param  array<string, mixed>  $layout
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private function seedLayoutKeys(array $layout, array $values): array
    {
        LayoutFields::walk($this->fieldsOf($layout), function (array $field) use (&$values): void {
            $name = FieldNames::of($field);

            if ($name !== null && ! Arr::has($values, $name)) {
                data_set($values, $name, null);
            }
        });

        return $values;
    }

    /**
     * @return array<string, mixed>
     */
    private function currentValues(ReviewForm $form): array
    {
        if ($form->modelId === null || $form->modelId === '') {
            return [];
        }

        $model = $form->modelClass::query()->find($form->modelId);

        return $model ? collect($model->toArray())->except(['created_at', 'updated_at'])->all() : [];
    }

    /**
     * @param  array<string, mixed>  $layout
     * @param  array<string, mixed>  $previous
     * @return array<string, mixed>
     */
    private function markProposedFields(array $layout, ReviewForm $form, array $previous): array
    {
        $keys = $form->highlightKeys();

        if ($keys === [] || ! is_array($layout['fields'] ?? null)) {
            return $layout;
        }

        $layout['fields'] = LayoutFields::map($layout['fields'], function (array $field) use ($keys, $form, $previous): array {
            $name = FieldNames::of($field);
            $key = is_string($name) ? $name : '';

            if ($key === '' || ! in_array($key, $keys, true)) {
                return $field;
            }

            if ($previous !== [] && ($previous[$key] ?? null) === ($form->values[$key] ?? null)) {
                return $field;
            }

            $field['highlight'] = true;

            return $field;
        });

        return $layout;
    }

    /**
     * A tab that shows another page belongs to the target's page, not to a review.
     *
     * @param  array<string, mixed>  $layout
     * @return list<array<string, mixed>>
     */
    private function panelTabs(array $layout): array
    {
        return array_values(array_filter(
            is_array($layout['tabs'] ?? null) ? $layout['tabs'] : [],
            fn(mixed $tab): bool => is_array($tab) && ! isset($tab['route']),
        ));
    }

    /**
     * @return list<array{name: string, label: string, icon: string|null}>
     */
    private function formActions(AiConfirmationHandler $handler): array
    {
        $actions = $handler instanceof HasReviewFormActions ? $handler->reviewFormActions() : [];

        return array_map(
            fn(string $name, array $action): array => ['name' => $name, 'label' => __($action['label']), 'icon' => $action['icon'] ?? null],
            array_keys($actions),
            array_values($actions),
        );
    }

    /**
     * Fills in only a title the relation field could not find itself.
     *
     * @param  array<int, mixed>  $panels
     * @param  array<string, string>  $titles
     * @return array<int, mixed>
     */
    private function withRelationTitles(array $panels, array $titles): array
    {
        if ($titles === []) {
            return $panels;
        }

        $titles = collect($titles)->mapWithKeys(fn(?string $title, string $key): array => [$key => $title])->filter()->all();

        $walk = function (array $node) use (&$walk, $titles): array {
            $title = ($node['kind'] ?? null) === 'field' ? ($titles[$node['name'] ?? ''] ?? null) : null;
            $relation = is_object($node['extra'] ?? null) ? ($node['extra']->relation ?? null) : null;

            if ($title !== null && isset($relation['id']) && $relation['title'] === '') {
                $node['extra'] = (object) [...(array) $node['extra'], 'relation' => [...$relation, 'title' => $title]];
            }

            foreach ($node as $key => $child) {
                if (is_array($child)) {
                    $node[$key] = $walk($child);
                }
            }

            return $node;
        };

        return $walk($panels);
    }

    /**
     * @return array{label: string, url: string}|null
     */
    private function link(?ModalTarget $target, string $fallbackLabel): ?array
    {
        $url = $target?->url();

        return $url === null ? null : ['label' => $target->label ?? $fallbackLabel, 'url' => $url];
    }

    /**
     * @param  array<string, mixed>  $pairs
     * @return list<array{label: string, value: string}>
     */
    private function pairs(array $pairs, bool $translate = false): array
    {
        return array_map(
            fn(string|int $label, mixed $value): array => ['label' => $translate ? __((string) $label) : (string) $label, 'value' => (string) $value],
            array_keys($pairs),
            array_values($pairs),
        );
    }

    private function handlerFor(AiConfirmation $confirmation): ?AiConfirmationHandler
    {
        return $this->aiConfirmationRegistryService->has($confirmation->type) ? $this->aiConfirmationRegistryService->handlerFor($confirmation->type) : null;
    }
}
