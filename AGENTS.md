# AGENTS.md — noerd/agents-php

Contributor notes for humans and AI agents working on the Noerd Agents module. The rules for
building WITH noerd (lists, details, pages, modals, modules, tests) come from the `noerd/framework`
Boost guideline and skills; the module-specific rules are in
`resources/boost/guidelines/core.blade.php`. Both are rendered into the host project's agent files
by `php artisan boost:update` (add `noerd/agents-php` to the `packages` array in `boost.json`).

## What this module is

The AI infrastructure of a noerd installation, built on `laravel/ai`: every agent call is logged
as an `AiRun` with its token usage and USD cost (`AiRunLoggerService::track()`), and an agent that wants to change data
proposes the change as an `AiConfirmation` that a person reviews and approves — the review
pages (`noerd-agents/AiConfirmationsList`, `noerd-agents/AiConfirmationReview`) ship here, the
handlers that describe and apply a proposal are contributed by the business modules.

There is no assistant in the application — people work with the data through MCP with their own
client (Claude, `noerd/mcp-php`). This module only serves the agents that modules write. An agent
that works with records gets the record tools of noerd/mcp-php on the `agent` channel and acts as an
agent user — an account created as an AI agent (Setup → Users) and chosen for it per tenant
(Setup → AI Agents); that account never signs in.

It is a support module: it registers NO tenant app and has no `navigation.yml`. Other modules
open its list narrowed to their `scope` from their own dashboard or navigation.

## Layout

- `src/Models/` — `AiRun`, `AiUsage`, `AiConfirmation`, `AiConfirmationSetting`, `AiUsageLimit`,
  `AiToolCall`, `AiAgentSetting`, `AgentUser` (tables `noerd_ai_*`)
- `src/Services/` — the run log (`AiRunLoggerService`, `AiRunAgentsService`), `AiBudgetService`, `AiProvidersService` (whether an
  agent's provider is set up) and the agents (`AgentRegistryService`, `AgentToolsService`, `AgentSettingsService`,
  `AgentUserService`, `AgentActingService`)
- `src/Agents/Concerns/UsesResourceTools.php`, `src/Tools/ActingTool.php` — the record tools of an agent, run as its agent user
- `src/Helpers/` (static only) — `AiPricing`, `AnthropicWorkspace`, `FailureMessage` (what a person may read of a failure)
- `src/Data/` — `ModalTarget`, `ReviewForm`, `ReviewDocument`, `AiBudgetMonth` (the figures of the budget page)
- `src/Confirmations/` — `AiConfirmationHandler` (the contract), `AiConfirmationRegistryService`
  (singleton, filled by other modules' providers), `AiConfirmationService`,
  `AiConfirmationReviewService` (the props and decisions of the review page)
- `src/Enums/` — `AiRunStatus`, `AiConfirmationStatus`
- `src/Resources/` — `AiConfirmationResource`, `AiRunResource`, `AiToolCallResource` (read-only), `AiAgentResource`,
  `Extensions/AgentUserExtension` (the field `is_agent` of a user)
- `src/CustomPages/` — `AiConfirmationReview` (the review page), `AiBudget` (the spending of the month); every screen is a `Route::noerd()` line
- `src/Dialogs/ApproveAiConfirmation.php`, `src/Actions/RejectAiConfirmation.php` (deciding, on every channel)
- `src/Commands/` — `NoerdAgentsInstallCommand`, `NoerdAgentsUpdateCommand`, `RecalculateAiCostsCommand`,
  `PruneToolCallsCommand`, `SetAiLimitCommand`
- `src/Providers/NoerdAgentsServiceProvider.php` — the confirmation registry; migrations,
  translations, routes and commands through `NoerdModuleServiceProvider`
- `app-configs/noerd-agents/{lists,details,dialogs,custom}/` — the resources and the YAML of the pages; the installed
  copy lives in the host's `app-configs/noerd-agents/` — change both
- `resources/js/` — `noerd-module.ts`, the Inertia pages (`pages/`), the parts of the
  review page (`components/`) and the list cell of a cost (`cells/`)
- `routes/noerd-agents-routes.php` — inbox and review under `noerd`, the setup pages below the setup prefix (route
  names in the guideline)
- `database/migrations|factories/`, `tests/` (Pest), `resources/lang/{de,es,fr}.json`

## Commands

- `php artisan noerd:install-agents` — publishes the YAML and offers to migrate; registers NO
  tenant app on purpose (see the guideline) — never switch it to `runModuleInstallation()`
- `php artisan noerd:update-agents` — idempotent YAML update, discovered by `noerd:update-all`

## Working on the module

- Tests bind `Noerd\Agents\Tests\TestCase` (the core's `ModuleTestCase`: Testbench, sqlite in memory): `vendor/bin/pest`,
  inside a host `php artisan test --compact app-modules/noerd-agents/tests`. Tests prove mechanics, never the
  current YAML configuration; confirmation tests use the synthetic handlers in `tests/Fixtures`
  (`ZzRunHandler`, `ZzOtherScopeHandler`) — never a business module.
- Format with the module's `pint.json`: `vendor/bin/pint --dirty` from the package root
- Keep the module independent of other optional modules: it must never reference a handler,
  model or page of a business module — the dependency runs the other way (a module registers its
  handlers on the registry in its own provider). `ModuleBoundaryTest` checks the declared
  dependencies.
- A review form renders the target's detail YAML; the target's controller and page are never
  called or modified. Do not add AI-specific code to any detail to make its records proposable.
- The module ships no `custom_attributes` column; project-specific fields belong in the
  proposing module's models, never here
- When a feature changes: update the YAML in both places, `resources/lang/{de,es,fr}.json`, the tests,
  `resources/boost/guidelines/core.blade.php` and `README.md`
- Prices (`resources/prices.php`) come from the price page of the provider, never from memory
- Releasing: the tag is the version (`composer.json` has no `"version"` field); date the entry in `CHANGELOG.md`
