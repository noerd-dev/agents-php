# noerd/agents-php

AI agents for [noerd](https://noerd.dev) applications, built on the [Laravel AI SDK](https://laravel.com/docs/ai-sdk).

- **Agents with record tools.** An agent searches, reads and writes the records of your application through the same
  rules as a form. It acts as an account of its own, with that account's permissions.
- **A log of every run** with its agent, model, tokens and cost, and every tool call with its arguments.
- **A budget** per tenant and calendar month. It stops an agent before its next step.
- **Proposals.** Where a person should decide, the agent proposes the change, and a person corrects, approves or rejects it,
  on the screen or over MCP.

Agents work in the background: a job, a schedule or a button starts them. There is no chat in the application. A person who
wants to talk to it uses their own assistant over [`noerd/mcp-php`](https://noerd.dev/docs/mcp).

The full guide is [AI agents](https://noerd.dev/docs/agents).

## Requirements

- PHP 8.5 and Laravel 13
- An installed `noerd/framework` (`php artisan noerd:install`) with `@noerd/react`
- The key of an AI provider

`laravel/ai` and `noerd/mcp-php` come along: an agent uses the same tools as an assistant over MCP. Like every installation of
`noerd/mcp-php`, set it up with `php artisan noerd:install-mcp`, or switch the endpoint off with `NOERD_MCP_ENABLED=false`.

## Installation

```bash
composer require noerd/agents-php
php artisan noerd:install-agents
npm run build
```

Accept the migration when the command asks. The command also publishes the YAML of the screens, adds **AI Usage**, **AI Budget** and
**AI Agents** to the setup, and the checkbox **AI agent** to Setup → Users. After an update of the package run `php artisan noerd:update-agents`
(part of `noerd:update-all`).

Then set the key of your provider in `.env`:

```env
ANTHROPIC_API_KEY=sk-ant-…
```

## An agent with record tools

```php
#[Provider(Lab::Anthropic)]
#[MaxSteps(30)]
class CustomerCleanupAgent implements Agent, HasTools
{
    use Promptable;
    use UsesResourceTools;

    public function __construct(private readonly int $tenantId) {}

    public function instructions(): string
    {
        return 'Correct the spelling of city names. Change nothing else.';
    }

    protected function agentTenantId(): int
    {
        return $this->tenantId;
    }
}
```

Three things decide together what it may do, and each can only take something away:

1. **The YAML**: the list and the form name `agent` in their `channels:`.
2. **The registration** in a service provider:

   ```php
   app(AgentRegistryService::class)->register(
       CustomerCleanupAgent::class,
       'Customer cleanup',
       resources: ['customer' => ['list_customers', 'update_customer']],
   );
   ```

3. **The permissions of its agent user.** Create a new account under **Setup → Users** with **AI agent** ticked (it can never sign
   in) and choose it under **Setup → AI Agents**. Without one the agent has no tools.

Run it inside `track()`:

```php
$response = AiRunLoggerService::track(
    agentClass: CustomerCleanupAgent::class,
    callback: fn () => (new CustomerCleanupAgent($tenantId))->prompt($prompt),
);
```

`track()` logs the run and returns the answer. Use it for every call of the AI SDK that answers text, structured data or
embeddings. A stream stays `running` in the log until it was read. A command without a tenant context passes `tenantId:`.

## A proposal

A handler describes one kind of change: how it reads, which form shows it and what happens on approval.

```php
app(AiConfirmationRegistryService::class)->register(UpdateCustomerHandler::class);

app(AiConfirmationService::class)->proposeOrApply(
    $customer->tenant_id,
    UpdateCustomerHandler::type(),
    $customer,
    ['city' => 'Munich'],
);
```

It waits in **AI Confirmations** (route `noerd-agents.ai-confirmations.index`). A tenant can switch the review off per kind with
`AiConfirmationSetting::set()`; then the change is applied at once and the proposal stays as a record of it. Who may decide is the
permission the change itself needs, or the handler's own rule (`AuthorizesDecision`). The handler contract is explained in
[Letting a person decide](https://noerd.dev/docs/agents#letting-a-person-decide).

## Configuration

| Environment | What it decides |
|---|---|
| `NOERD_AI_MONTHLY_LIMIT_USD` | The budget of every tenant per calendar month. Empty: no limit |
| `NOERD_AI_FALLBACK_PRICE_INPUT`, `NOERD_AI_FALLBACK_PRICE_OUTPUT` | US dollars per million tokens for a model missing from the price table (10 and 50) |
| `ANTHROPIC_WORKSPACE_ID` | The workspace, needed with an organization-level Anthropic key |

The package ships the prices of the common models (`resources/prices.php`), and an update brings new ones. Your own go into
`pricing.models` of `config/noerd-agents.php` (`php artisan vendor:publish --tag=noerd-agents-config`). Name only what is missing or
different there:

```php
'models' => [
    'anthropic' => ['claude-opus-5-6' => ['input' => 3.5, 'output' => 17.5]], // a negotiated price
],
```

A dated id has the price of its base id. A model without a price is charged the fallback price and named in the log;
of a provider with the driver `ollama` it costs nothing.

`noerd-agents:set-limit` gives one tenant a budget of its own, no limit, or the default again:

```bash
php artisan noerd-agents:set-limit 3 50
php artisan noerd-agents:set-limit 3 --unlimited
php artisan noerd-agents:set-limit 3 --default
```

**Setup → AI Budget** shows what is used this month and whether the spending is ahead of the day.

## Commands

| Command | What it does |
|---|---|
| `noerd:install-agents`, `noerd:update-agents` | Install and update the package |
| `noerd-agents:prune-tool-calls {--days=}` | Deletes logged tool calls older than `tool_calls.retention_days` (90). Schedule it: their arguments are business data |
| `noerd-agents:recalculate-ai-costs {--since=} {--all}` | Prices usages stored without a cost |
| `noerd-agents:set-limit {tenant} {usd?} {--unlimited} {--default}` | Sets the monthly AI budget of a tenant |

## Tables

`noerd_ai_runs`, `noerd_ai_usages`, `noerd_ai_tool_calls`, `noerd_ai_usage_limits`, `noerd_ai_agent_users`,
`noerd_ai_agent_settings`, `noerd_ai_confirmations` and `noerd_ai_confirmation_settings`. The prompt of a run is not stored.
Passwords, tokens and write-only fields among the arguments of a tool call are stored as `[redacted]`.

## Contributing

See [CONTRIBUTING.md](CONTRIBUTING.md). Report a vulnerability as described in [SECURITY.md](SECURITY.md).

## License

[MIT](LICENSE)
