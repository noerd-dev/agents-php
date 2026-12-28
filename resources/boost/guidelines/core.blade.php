@verbatim
## Noerd Agents Module

AI run logging, usage accounting and the human-in-the-loop confirmation layer for noerd
applications (Composer package `noerd/agents-php`, namespace `Noerd\Agents`, built on `laravel/ai`). It is a SUPPORT module: no tenant app, no
`navigation.yml` — its pages are opened by the modules that contribute confirmation handlers and
from the setup area. There is NO assistant in the application: a person talks to the data through
MCP with their own client (Claude, `noerd/mcp-php`); this module only serves the AGENTS that
modules write — started by a job, an event or a button, never by a chat. Never add a chat, a chat
history or an assistant page here. An agent that works with records does so with resource tools on
the `agent` channel, as its agent user (see "Agents with resource tools"). Every screen is an
Inertia page in React. The framework rules (resources, pages, frames, settings, tests, translations)
come from the `noerd/framework` guideline — this block only adds what is specific to this module.

### Domain

- Models in `src/Models/`, all `$guarded = []`, tables `noerd_ai_*`:
  `AiRun` (`noerd_ai_runs` — status, provider, model, `started_at`/`finished_at`; has many
  `AiUsage`), `AiUsage` (`noerd_ai_usages` — prompt/completion/total tokens, `cost_usd` decimal:6, no
  `updated_at`; reached through its run),
  `AiConfirmation` (`noerd_ai_confirmations` — `type`, `scope`, `status`, `payload`
  array, `subject` + `result` morphs, `auto_applied`, `decided_by`/`decided_at`, `error`; scopes
  `pending()`, `inScope()`; factory `AiConfirmationFactory`), `AiConfirmationSetting`
  (`noerd_ai_confirmation_settings` — per tenant and type; a MISSING row means "requires confirmation";
  static `requiresConfirmation()` / `set()` take an explicit tenant id)
- `AiToolCall` (`noerd_ai_tool_calls`), `AiAgentSetting` (`noerd_ai_agent_settings`), `AiUsageLimit` (`noerd_ai_usage_limits`)
  and `AgentUser` (`noerd_ai_agent_users`). Every model except `AiUsage` and `AgentUser` uses `NoerdModel`; the module
  ships NO `custom_attributes`
- Enums: `AiRunStatus` (running/completed/failed), `AiConfirmationStatus`
  (pending/approved/rejected — a failing apply keeps a proposal pending with its `error`) — both string-backed and cast on the models

### Run logging

- Wrap EVERY `laravel/ai` call in `AiRunLoggerService::track(agentClass:, callback:, tenantId:, userId:)`:
  it creates the `AiRun` as `running`, runs the callback, records an `AiUsage` from a
  `TextResponse` (`StructuredTextResponse` included) or an `EmbeddingsResponse` and marks the run
  `completed`, or `failed` and re-throws. Never write `noerd_ai_runs`/`noerd_ai_usages` by hand
- A STREAM (`->stream()`) comes back from `track()` unread: its run stays `running` until the stream was
  read to its end (`completed`) or broke (`failed`). Its steps, tool calls and budget belong to the run
  through laravel/ai's `invocationId`
- The run names its provider and model BEFORE the call, so a failed run is never attributed to
  `ai.default`: the agent class's `#[Provider]` (of a failover list the first entry) and
  `#[Model]` attributes; an agent that picks them at runtime (`provider()` / `model()`) passes
  `provider:` / `model:` to `track()`. A response overrides both
  with what it reports
- The tenant comes from `TenantHelper::currentTenantId()` (the `TenantContextService`, else the noerd
  user's `selected_tenant_id`); headless callers (commands, jobs) pass `tenantId` (and `userId`)
  explicitly — without any of them it throws a `RuntimeException`.
  The prompt is never stored
- `noerd_ai_runs.agent` holds the short class name of the agent (`CustomerCleanupAgent`), so usage can be
  broken down by feature
- The runs are shown READ-ONLY through the resource `ai_run` (its YAML `access: admin`, operations `list` +
  `get`, `AiRunResource`): no controller — one `Route::noerd()` line below the setup prefix behind
  `['noerd']` (`access: admin` selects the setup navigation; `->except(['create', 'store', 'edit',
  'update', 'destroy', 'changed'])`,
  `openRecord.as: show`), routes `noerd-agents.ai-runs.index` / `.show`, pages
  `noerd-agents/AiRunsList` / `noerd-agents/AiRunDetail`; the tool calls (`noerd-agents.ai-tool-calls.index`, `scopes:
  ai_run_id`, a row opens the call with its arguments, `.show`) and the agent users (`noerd-agents.ai-agents.*`) the same way, in the setup navigation "Administration → AI Usage"
  (added by `ensureModuleSetup()` on install AND update). Tokens, cost and user are read-only fields
  of the resource (`currentValue()` → `AiRun::totalTokens()`, `costUsd()` — a number of four decimals, null
  while nothing was priced, drawn with " USD" by the field type and list cell `aiCost` —, `userName()`); the period of the list is the pair of `filters:`
  `started_from` / `started_until` (no columns, compared with `>=` / `<=` in
  `AiRunResource::applyFilters()`), the agent filter a `filterable` field
- `AiPricing::calculate($provider, $model, $promptTokens, $completionTokens)` prices in USD per 1M
  tokens from the shipped `resources/prices.php` with `config('noerd-agents.pricing.models')` of the project laid over
  it, model by model (by provider and model id; a dated or
  `-latest` id has the price of its base id, another version or variant NEVER does; `long` is the price of a
  request above its `above` prompt tokens) and returns `null` for unknown combinations.
  `AiPricing::charge()` — what the logger stores in `cost_usd` — falls back to
  `noerd-agents.pricing.fallback` for a model missing from the table and logs a warning, so an
  unknown model never runs for free against the budget; a model of a provider with the driver `ollama` costs
  nothing unless the project names a price. A project names only its own or deviating prices in its config; a price of the package comes from the provider's price page
- `php artisan noerd-agents:recalculate-ai-costs [--since=Y-m-d] [--all]` prices usages stored
  without a cost (default: the current month)
- `php artisan noerd-agents:prune-tool-calls [--days=]` deletes logged tool calls older than
  `noerd-agents.tool_calls.retention_days` (90) — their arguments are business data; the host schedules it.
  Runs and usages stay: they are the basis of the budget

### Budget (monthly limit per tenant)

- `Services\AiBudgetService`: a tenant may spend `limitFor($tenantId)` USD per calendar month (app
  timezone); `spentThisMonth()` sums `noerd_ai_usages.cost_usd` of its runs started this month
- The limit: the tenant's `noerd_ai_usage_limits` row (`AiUsageLimit`, at most one per tenant) —
  `unlimited` = no limit, `monthly_limit_usd` = its own limit — else
  `config('noerd-agents.limits.monthly_usd')` (`NOERD_AI_MONTHLY_LIMIT_USD`; empty = no default limit).
  The rows are written by the operator with `noerd-agents:set-limit {tenant} {usd?} {--unlimited} {--default}`
  (`--default` deletes the row), there is no screen for them
- Setup → AI Budget (the custom page `CustomPages\AiBudget`, route `noerd-agents.ai-budget`, `access: admin`,
  read-only) shows the spending of the month against the share of the month that has passed;
  `Data\AiBudgetMonth` (`AiBudgetService::currentMonth()`) is the ONE home of these figures (`allowance()`,
  `isOverPace()`, `usedPercent()`). MCP reads them with the tool `ai_budget_current_month`. Being over
  the pace only shows, it never stops a run
- `AiRunLoggerService::track()` calls `AiBudgetService::ensureAvailable()` before it creates the run: a used-up
  budget throws `AiBudgetExceededException` (translated message for the person), nothing is logged
  or sent. A run of several steps (an agent with tools) is counted STEP BY STEP: the provider's
  listeners on laravel/ai's `StepCompleted` / `StepFailed` store an `AiUsage` per step of the running
  run (`AiRunLoggerService::recordStep()`, tokens plus the fee of the provider tools it used —
  `noerd-agents.pricing.tools`, USD per call by provider and tool name, e.g. Anthropic's
  `web_search`), and `StartingStep` asks the budget again before every further step
  (`ensureBudgetForStep()`). A run that ends early keeps what it used, none runs on once the budget
  is gone; only the step going may overshoot it. The response of a run whose steps were counted is
  not counted again
- Features check `AiBudgetService::hasRemaining()` up front for a clear hint (before a job is
  queued) — `track()` stays the guard
- `Services\AiProvidersService` is the ONE rule whether an agent can run on a provider (`isAvailable()`):
  an entry of `config('ai.providers')` with a text driver whose key — Azure /
  OpenAI-compatible also their URL, Bedrock a key or an AWS access key, Ollama any key — is set in
  the environment. A feature asks it before it starts an agent, for a clear notice instead of a
  failing call. Never store an API key per tenant

### Confirmation layer

- An agent that wants to CHANGE data proposes instead of applying:
  `app(AiConfirmationService::class)->proposeOrApply($tenantId, Handler::type(), $subject, $payload)`
  records an `AiConfirmation` and applies it immediately (`auto_applied`, set only once applying
  succeeded; read it through `wasAppliedAutomatically()`) only when the tenant switched review for that type off. `propose()` never applies; `approve()` runs the
  handler's `apply()` inside a transaction under `lockForUpdate` and returns a no-longer-pending
  proposal untouched (double click safe); on failure the writes roll back, `error` is stored and the
  proposal stays pending. The message of the handler's exception is what the person reads (translate it); of a database or PHP
  error they read only "The proposal could not be applied.", the exception is reported (`Helpers\FailureMessage`). `proposeOrApplyForReview()` is the same for a person who started the
  proposal from a work list: a failing auto-apply returns the proposal (open, with its `error`)
  instead of throwing. `propose()`, `approve()` and `syncPrerequisite()` run the handler
  (`summarize()`, `prerequisite()`, `apply()`) inside `TenantContextService::run()` of the proposal's
  tenant, so a headless pipeline needs no context of its own.
  `reject()`, `pendingCount($tenantId, $scope)`, `pendingFor($subject, $type|$types)` — every call
  carries the tenant explicitly (headless pipelines);
  `pendingBySubject($types, $subjectClass, $ids)` (the open proposals of a page, keyed by subject
  id) answers "which rows of this page wait for a proposal" in one query
- Where a person goes with a proposal is `AiConfirmationService::targetFor($confirmation)`: its
  review page while it is open (`ModalTarget::review($id)` — the ONE home of the route
  `noerd-agents.ai-confirmations.edit` — or, for a handler that implements
  `Noerd\Agents\Confirmations\HasOwnReviewScreen`, its `reviewTarget()`: a review page of the owning
  module, e.g. two records side by side, which decides through
  `approve()` / `reject()` like the generic one), the handler's `resultTarget()` once applied,
  nothing for a rejected one. `reviewTargetFor()` is the page that shows it, open or decided — what the inbox
  opens (`openRecord.url: $review_url`). A `ModalTarget` is a ROUTE (`route`, `arguments`, `label`); `url()`
  gives the relative URL to open as a modal frame (null while the route is unknown). Never
  hard-code the review route or unpack a target by hand
- A WORK LIST whose rows a person turns into proposals (a module's inbox) is a page of the OWNING
  module: it asks `pendingBySubject()` which rows wait for a proposal and
  opens one with its `targetFor()` URL as a modal; the decision closes the frame and the list reads
  again. There is no shared trait or cell for it here
- One HANDLER per action type implements `Noerd\Agents\Confirmations\AiConfirmationHandler`:
  static `type()` (stored in `noerd_ai_confirmations.type`, key of the tenant setting), `scope()`
  (the owning module, e.g. `sales`) and `shownModels()` (the models a proposal shows records of), `label()`, `summarize()`, `describe()`, `apply()`,
  `subjectLabel()`, `subjectTarget()`/`resultTarget()` (return a `ModalTarget` naming a route),
  `reviewForm()` (a `ReviewForm` or
  `null`), `reviewedValues()` (form values back into payload — undo any display formatting
  `reviewForm()` applied; a `type: text` money field shown as `"1.234,56"` would reach `apply()`
  as `1.0`, a `type: currency` field already binds a plain decimal) and `prerequisite()`
- DECIDING a proposal (approve AND reject) is authorised: `AiConfirmationService::mayDecide()` is
  the ONE rule, asked by the review page (buttons hidden; approve, reject and form actions answer 403)
  and by `approve()`/`reject()` of the service itself (`AuthorizationException`) whenever a person
  is signed in — a headless pipeline (no signed-in person) decides without it, so the auto-apply
  of `proposeOrApply()` keeps working. A person decides only proposals of the tenant they work in.
  A handler names its own rule by implementing `Noerd\Agents\Confirmations\AuthorizesDecision`
  (`mayDecide($confirmation)`); the default is the object permission on the review form's
  `modelClass` (create without `modelId`, write with one), for a handler without a form the write
  permission on the subject's model. A module page that decides through the service (its own
  review page, a work list) asks `mayDecide()` before it offers the buttons
- WHO SEES a proposal is `AiConfirmationService::visible($query)`, the ONE rule of the list, its counts, the review pages, MCP
  (`AiConfirmationResource::newQuery()`, another one is a 404) and `pendingCount()`: who may read EVERY model of its handler's
  `shownModels()`, who may decide it while it is open, and who decided it. Without a signed-in person nothing is
  narrowed; `pendingFor()` and `pendingBySubject()` never narrow
- `prerequisite()` is the "decide this one first" relation and NEVER a block: `propose()` mirrors
  the handler's answer into `noerd_ai_confirmations.depends_on_id`, `approve()`/`reject()` empty it on
  every dependent (inside approve's transaction, so a failing `apply()` keeps them waiting), and the
  review page re-asks the handler on every load (the frame reads again when a modal above it closes) — repairing a stale
  column and keeping the notice right. The inbox sorts on the column (`defaultSort: depends_on_id
  asc`, null first); a blocked
  proposal is never hidden or filtered and stays approvable, e.g. after correcting the value by hand
- Register handlers in the OWNING module's provider `boot()`:
  `app(AiConfirmationRegistryService::class)->register(Handler::class)`. The registry singleton starts
  empty; `types($scope)` feeds a module's settings switches (`AiConfirmationSetting::set()`).
  This module never references a business module
- Review form rule: `ReviewForm(yaml:, modelClass:, values:, relationTitles:,
  highlight:, info:, modelId:, documents:, dialog:)` names the target's detail YAML (with `dialog: true` a dialog YAML), which the review page
  RENDERS ITSELF (`getComponentFields()`, only the writable fields, the proposed ones highlighted) —
  the target's page is never called and never modified. A detail must not learn that
  an AI exists. What the target's resource class adds (`reactions()`, `detailLayout()`, `screenLayout()`, a
  formatting of values) does not happen here — reproduce it in `reviewForm()`/`reviewedValues()`. Approval is gated by `mayDecide()`. A form
  with a `modelId` is filled with the stored record, so only who may read `modelClass` sees it; anybody else
  gets the facts of `describe()`. The browser and MCP get only the fields of the form; a stored password or write-only value is
  shown empty and stays as it is when left empty
- A button of the foreign YAML (`action:`, `dialog:`, `lookup:`) does not exist on the
  review page, so the page DROPS it — unless the handler implements
  `Noerd\Agents\Confirmations\HasReviewFormActions` (`reviewFormActions()` names the actions,
  `runReviewFormAction($action, $formValues, $confirmation)` returns the filled form and throws a
  `ValidationException` for an error, keyed by the field name of the YAML).
  The page offers such an action as a button that runs its read-only tool `fill` with the form values
  and fills the form with the answer; nothing is saved. Share the logic with the target detail through a service of the owning
  module — never by calling the target's page. A button with `route:` stays a link; a tab with `route:`
  is dropped (the review page is no record of that type)
- The file a proposal was read off is shown ABOVE the form: `documents:` is a list of
  `Noerd\Agents\Data\ReviewDocument` (`url`, `name`, `kind` pdf|image|file, `thumbnailUrl`;
  build it with `ReviewDocument::fromExtension()` so every module maps extensions the same way).
  Only URLs travel — this module never touches a media library; the handler resolves the file. The
  pane is `resources/js/components/DocumentPreview.tsx` (a PDF in the browser's viewer inside an
  `<iframe>`, images inline, other files as a link)
- DECIDING is two steps of the resource `ai_confirmation` (named by its detail YAML), so the
  screen and MCP decide the same way: `approve_ai_confirmation` (a DIALOG, `src/Dialogs/`, whose YAML `approve-ai-confirmation-dialog.yml` is its input: `record` — type `map` — =
  the reviewed values of the review form, by field name; left out = the proposal as it stands) and
  `reject_ai_confirmation` (an ACTION, `src/Actions/`), both through `AiConfirmationReviewService::approve()` / `reject()`
  (`mayDecide()`, the rules of the target's form). A module's own review page (`HasOwnReviewScreen`)
  decides the same way. A failing
  `apply()` keeps its `error` even inside the gateway's transaction (written again after the
  rollback). A proposal decided meanwhile is REFUSED on every channel (`ResourceRefusedException` naming its
  status), never answered as if the decision counted
- A client of MCP decides on what the page shows: `get_ai_confirmation` answers `record` (the values of
  the review form), `details` (`describe()` plus the form's `info`), `error` and `review_url` — `show: false`
  fields of the detail YAML, built by `AiConfirmationReviewService::formValues()` / `facts()`
- A proposal is never decided from the list — only on its review page
  (the custom page `CustomPages\AiConfirmationReview`, route `noerd-agents.ai-confirmations.edit`, props built by
  `Confirmations\AiConfirmationReviewService::present()`). The form is the target's detail YAML with the
  proposed values; its tools are `approve` (the reviewed `record`), `reject` and `fill`. A
  missing required field answers a validation error with the "Not saved — these fields are still
  missing" message, a filled but invalid one "please check these fields", a failing `apply()` a `ResourceRefusedException`: the proposal stays open with
  the reason. In a frame a decision answers `{flash, redirect: null}` and the page closes the
  modal — the list reads again; a proposal opened as a page goes back to itself and shows its new
  status. The reviewer picks the next one from the list — the way to the created record is "Open
  result" on the decided proposal. Never chain into the next proposal automatically

### Agents with resource tools (the `agent` channel)

- An agent of laravel/ai (`implements HasTools`, trait `Agents\Concerns\UsesResourceTools`,
  `agentTenantId()`) gets the record tools of noerd/mcp-php (`ResourceTools::for($types,
  ResourceContext::AGENT, $tenantId)`) — `list_/get_/create_/update_/delete_{key}`, the actions and
  lookups the screens offer on the `agent` channel (`channels:` of the YAML must NAME `agent`; a file
  open to `mcp` is not open to agents) and `describe_/get_/update_settings` for the settings whose
  YAML names it. It
  WRITES DIRECTLY through the gateway — no proposal. `Services\AgentToolsService::for()` is the ONE
  place the tools are built; never hand an agent a gateway, a model or a tool of its own for a record
- A module registers its agent in its provider's `boot()`:
  `app(AgentRegistryService::class)->register(Agent::class, 'Label', resources: ['order', 'customer' => ['list_customers', 'update_customer']], settings: ['sales'])`
  — the whitelist: a resource by its key (every tool its screens open on `agent`) or with the tools
  it gets of it, and the settings keys it may read and change; its key is the class name without
  namespace (the run log's). A registration NARROWS, it never opens: what an agent gets is the
  intersection of the `agent` channel of the YAML, its registration and the permissions of its agent
  user. Give an agent the fewest tools its job needs — one that reads web pages must not be able to
  list or change records (a page may try to steer it). The form of Setup → AI Agents shows what the
  agent really gets in the tenant (read-only field `tools`, `AgentToolsService::overview()`, with
  the reason for a named tool it does not get)
- An agent ALWAYS acts as an AGENT USER: an account an administrator created as an AI agent
  (Setup → Users, field `is_agent` of the core resource `noerd_user`,
  `Resources\Extensions\AgentUserExtension`, table `noerd_ai_agent_users`, `AgentUserService` — only a NEW
  account, never a person's) and chose for the agent in the tenant (Setup → AI Agents,
  `noerd-agents.ai-agents.*`, resource `ai_agent`, table `noerd_ai_agent_settings`, rules in
  `AgentSettingsService` — a registered agent, once per tenant, an agent user who is a member of
  it). Without one the agent has NO tools. The user's profile and roles (the grants of a permissions module) decide
  what it may; the change history, `noerd_ai_runs.user_id` (a run nobody started) and every tool call
  name it. An agent user NEVER signs in (the provider's sign-in blocker `noerd-agents.agent_users` on the
  core's `SignInBlockerRegistryService`)
- Every tool runs in `Tools\ActingTool` (a laravel/ai `McpServerTool`): describing and running it
  happens in `AgentActingService::run()` — the noerd guard names the agent user, the tenant context
  is the agent's, both restored afterwards — and each call is logged as an `AiToolCall`
  (`noerd_ai_tool_calls`: run, agent user, tool, arguments, `ok`/`error`, message; secret-named, write-only and `password` fields are stored as `[redacted]`),
  shown by the run's tile "Tool Calls" (`noerd-agents.ai-tool-calls.index?ai_run_id=`). Run the agent in
  `AiRunLoggerService::track()` so the calls belong to its run
- An agent asks nobody: an action with `$confirm` runs at once (its tool says "needs care"), a step
  only a screen can do is never offered. What an agent must not do without a person is a grant its
  agent user does not get — or the proposal layer above

### Structure

- Resources: `ai_confirmation` (list + get and the two decision actions — never written as a
  record; `scope` filterable, `filters:` `confirmation_status` — pending by default, `all` for
  everything —, read-only fields `type_label`, `proposal`, `source_label`, `decision`, `details`, `record`,
  `review_url` from the handler of the type) and `ai_run` (above). The inbox is its list (a `Route::noerd()` line without the form routes, optional scope `scope`, page
  `noerd-agents/AiConfirmationsList`; the status filter stands in its list YAML, pending by default; the agent filter of the run log is the picklist `aiRunAgents`)
- Frontend (`resources/js/`): `noerd-module.ts` registers `pages/**` and `cells/**` under `noerd-agents/`; `components/` holds the parts of the review page (`DecisionBar`,
  `DocumentPreview`, `ReviewNotices`, `ReviewPairs`) — never a component under `pages/`
- YAML: `app-configs/noerd-agents/{lists,details,dialogs,custom}/` — keep the module copy and the
  installed project copy (`app-configs/noerd-agents/…`) in sync. It resolves through the owner-app
  fallback, so the pages work before the YAML is published
- Routes: `routes/noerd-agents-routes.php` — the inbox and review under `['noerd']` (NO `app-access`
  gate, there is no app): `noerd-agents.ai-confirmations.index|edit|action|dialog`; the run
  log, its tool calls and the agent users as `Route::noerd()` lines below the setup prefix
- A module opens its inbox with a link to `noerd-agents.ai-confirmations.index` and `scope: {module}`
  and counts it with `AiConfirmationService::pendingCount($tenantId, '{module}')`
- Translations: `resources/lang/{de,es,fr}.json` (English keys); migrations and the factory live in the
  module; config `config/noerd-agents.php` (merged; publish tag `noerd-agents-config`):
  `anthropic.workspace_id` (`ANTHROPIC_WORKSPACE_ID`) — `Helpers\AnthropicWorkspace::applyHeader()`
  adds the `anthropic-workspace-id` header to `ai.providers.anthropic` on boot, which an
  organization-level Anthropic key needs on every request (for every agent of the installation)

### Commands

- `php artisan noerd:install-agents [--force]` — the install command of a support module WITHOUT
  app-configs navigation: it uses `InstallsNoerdModule` and declares only `getModuleName()` and
  `getAppConfigsDir()` (publishes `app-configs/noerd-agents/`, offers the migration) — deliberately NOT
  `HasModuleInstallation`, which would register a tenant app nobody needs. `ensureModuleSetup()`
  adds "AI Usage", "AI Budget" and "AI Agents" to the setup navigation and the field `is_agent` to Setup → Users
- `php artisan noerd:update-agents [--force]` — republishes the YAML; picked up by
  `noerd:update-all`
- `php artisan noerd-agents:recalculate-ai-costs`, `noerd-agents:prune-tool-calls` — see "Run logging"; `noerd-agents:set-limit` — see "Budget"
- Demo data: none — runs, usages and confirmations are never seeded

### Tests

- Pest tests in `tests/` (`Feature`, `Http`, `Unit`), bound to `Noerd\Agents\Tests\TestCase`
  (+ `RefreshDatabase` where rows are written); run with `vendor/bin/pest`, inside a host with
  `php artisan test --compact app-modules/noerd-agents/tests`
- `tests/Fixtures/ZzRunHandler` / `ZzOtherScopeHandler` are synthetic handlers whose `apply()`
  records an `AiRun` — the module's tests never depend on a business module
  (`ModuleBoundaryTest` asserts the declared dependencies). `AiRunLoggerTest` builds
  `TextResponse` objects by hand instead of calling a provider
- The pages are proven over HTTP (`tests/Http/`): the review page with the runtime routes and
  detail YAML of `Tests\Concerns\InteractsWithReviewFixtures` (`zzReviewFixtures()`, `zzFrame()`
  for the frame headers)
- Prove mechanics, never the current YAML configuration (see the `noerd-testing` skill)

### Reference implementations

- `src/Services/AiRunLoggerService.php` — wrapping an agent call with tenant resolution and failure path
- `src/Confirmations/AiConfirmationService.php` — locked, transactional approve
- `src/Confirmations/AiConfirmationReview.php` + `pages/AiConfirmationReview.tsx` — rendering
  another module's detail YAML as a review form that decides instead of saving
- `tests/Fixtures/ZzRunHandler.php` — the complete handler contract in the smallest form
- `src/Commands/NoerdAgentsInstallCommand.php` — install command of a support module

@endverbatim
