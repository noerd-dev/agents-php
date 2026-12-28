<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Anthropic
    |--------------------------------------------------------------------------
    |
    | An organization-level Anthropic API key is not bound to a workspace and
    | must name one on every request (header anthropic-workspace-id); a
    | workspace-scoped key leaves this empty.
    |
    */

    'anthropic' => [
        'workspace_id' => env('ANTHROPIC_WORKSPACE_ID'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Budget
    |--------------------------------------------------------------------------
    |
    | What a tenant may spend on AI per calendar month in USD, unless the
    | operator gave it an own limit (noerd_ai_usage_limits). Empty: no default limit.
    |
    */

    'limits' => [
        'monthly_usd' => env('NOERD_AI_MONTHLY_LIMIT_USD'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Pricing
    |--------------------------------------------------------------------------
    |
    | The package ships the prices of the common models. Name only your own here:
    | a further model or another price, in USD per 1,000,000 tokens, by provider
    | and model id. A model without a price is charged the fallback price, a
    | local one (driver "ollama") nothing.
    |
    */

    'pricing' => [
        'models' => [
            // 'anthropic' => ['claude-opus-5-6' => ['input' => 4.0, 'output' => 20.0]],
        ],

        // USD per call of a tool the provider runs itself, by provider and tool name.
        'tools' => [
            // 'anthropic' => ['web_search' => 0.01],
        ],

        'fallback' => [
            'input' => (float) env('NOERD_AI_FALLBACK_PRICE_INPUT', 10.0),
            'output' => (float) env('NOERD_AI_FALLBACK_PRICE_OUTPUT', 50.0),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Tool Call Log
    |--------------------------------------------------------------------------
    |
    | The logged tool calls carry business data in their arguments. Schedule
    | noerd-agents:prune-tool-calls, which deletes those older than this.
    |
    */

    'tool_calls' => [
        'retention_days' => 90,
    ],

];
