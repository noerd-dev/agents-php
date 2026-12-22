<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Shipped Prices
|--------------------------------------------------------------------------
|
| USD per 1,000,000 tokens by provider and model id, from the price pages of
| the providers. `long` is the price of a request with more than `above`
| prompt tokens. A project adds or corrects prices in config/noerd-agents.php.
|
*/

return [

    'models' => [
        'anthropic' => [
            'claude-fable-5-2' => ['input' => 8.0, 'output' => 40.0],
            'claude-fable-5-1' => ['input' => 10.0, 'output' => 50.0],
            'claude-fable-5' => ['input' => 10.0, 'output' => 50.0],
            'claude-opus-5-6' => ['input' => 4.0, 'output' => 20.0],
            'claude-opus-5-5' => ['input' => 4.0, 'output' => 20.0],
            'claude-opus-5' => ['input' => 5.0, 'output' => 25.0],
            'claude-opus-4-8' => ['input' => 5.0, 'output' => 25.0],
            'claude-opus-4-7' => ['input' => 5.0, 'output' => 25.0],
            'claude-opus-4-6' => ['input' => 5.0, 'output' => 25.0],
            'claude-opus-4-5' => ['input' => 5.0, 'output' => 25.0],
            'claude-opus-4-1' => ['input' => 15.0, 'output' => 75.0],
            'claude-opus-4' => ['input' => 15.0, 'output' => 75.0],
            'claude-sonnet-5-6' => ['input' => 2.0, 'output' => 10.0],
            'claude-sonnet-5-5' => ['input' => 2.0, 'output' => 10.0],
            'claude-sonnet-5' => ['input' => 2.0, 'output' => 10.0],
            'claude-sonnet-4-6' => ['input' => 3.0, 'output' => 15.0],
            'claude-sonnet-4-5' => ['input' => 3.0, 'output' => 15.0],
            'claude-sonnet-4' => ['input' => 3.0, 'output' => 15.0],
            'claude-haiku-5-5' => ['input' => 0.10, 'output' => 0.50, 'long' => ['above' => 100_000, 'input' => 0.50, 'output' => 2.50]],
            'claude-haiku-4-5' => ['input' => 1.0, 'output' => 5.0],
        ],
        'openai' => [
            'gpt-6.3-astra' => ['input' => 8.0, 'output' => 40.0, 'long' => ['above' => 272_000, 'input' => 16.0, 'output' => 60.0]],
            'gpt-6.2-astra' => ['input' => 8.0, 'output' => 40.0, 'long' => ['above' => 272_000, 'input' => 16.0, 'output' => 60.0]],
            'gpt-6.2-sol' => ['input' => 2.0, 'output' => 10.0, 'long' => ['above' => 272_000, 'input' => 4.0, 'output' => 15.0]],
            'gpt-6.1-sol' => ['input' => 2.0, 'output' => 10.0, 'long' => ['above' => 272_000, 'input' => 4.0, 'output' => 15.0]],
            'gpt-6.1-terra' => ['input' => 1.0, 'output' => 5.0, 'long' => ['above' => 272_000, 'input' => 2.0, 'output' => 7.50]],
            'gpt-6-astra' => ['input' => 10.0, 'output' => 50.0, 'long' => ['above' => 272_000, 'input' => 20.0, 'output' => 75.0]],
            'gpt-6-sol' => ['input' => 2.0, 'output' => 10.0, 'long' => ['above' => 272_000, 'input' => 4.0, 'output' => 15.0]],
            'gpt-6-luna' => ['input' => 0.10, 'output' => 0.50, 'long' => ['above' => 272_000, 'input' => 0.20, 'output' => 0.75]],
            'gpt-5.6-sol' => ['input' => 5.0, 'output' => 30.0, 'long' => ['above' => 272_000, 'input' => 10.0, 'output' => 45.0]],
            'gpt-5.6-terra' => ['input' => 2.0, 'output' => 12.0, 'long' => ['above' => 272_000, 'input' => 4.0, 'output' => 18.0]],
            'gpt-5.6-luna' => ['input' => 0.20, 'output' => 1.20, 'long' => ['above' => 272_000, 'input' => 0.40, 'output' => 1.80]],
            'gpt-5.5' => ['input' => 5.0, 'output' => 30.0, 'long' => ['above' => 272_000, 'input' => 10.0, 'output' => 45.0]],
            'gpt-5.5-pro' => ['input' => 30.0, 'output' => 180.0, 'long' => ['above' => 272_000, 'input' => 60.0, 'output' => 270.0]],
            'gpt-5.4' => ['input' => 2.50, 'output' => 15.0, 'long' => ['above' => 272_000, 'input' => 5.0, 'output' => 22.50]],
            'gpt-5.4-pro' => ['input' => 30.0, 'output' => 180.0, 'long' => ['above' => 272_000, 'input' => 60.0, 'output' => 270.0]],
            'gpt-5.4-mini' => ['input' => 0.75, 'output' => 4.50],
            'gpt-5.4-nano' => ['input' => 0.20, 'output' => 1.25],
            'gpt-5.3-codex' => ['input' => 1.75, 'output' => 14.0],
            'gpt-5.2' => ['input' => 1.75, 'output' => 14.0],
            'gpt-5.2-pro' => ['input' => 21.0, 'output' => 168.0],
            'gpt-5.1' => ['input' => 1.25, 'output' => 10.0],
            'gpt-4.1' => ['input' => 2.0, 'output' => 8.0],
            'gpt-4.1-mini' => ['input' => 0.40, 'output' => 1.60],
            'gpt-4o' => ['input' => 2.50, 'output' => 10.0],
            'gpt-4o-mini' => ['input' => 0.15, 'output' => 0.60],
            'text-embedding-3-large' => ['input' => 0.13, 'output' => 0.0],
            'text-embedding-3-small' => ['input' => 0.02, 'output' => 0.0],
        ],
        'voyageai' => [
            'voyage-4-large' => ['input' => 0.12, 'output' => 0.0],
            'voyage-4' => ['input' => 0.06, 'output' => 0.0],
            'voyage-4-lite' => ['input' => 0.02, 'output' => 0.0],
            'voyage-context-4' => ['input' => 0.12, 'output' => 0.0],
            'voyage-code-4' => ['input' => 0.12, 'output' => 0.0],
            'voyage-3.5' => ['input' => 0.06, 'output' => 0.0],
            'voyage-3.5-lite' => ['input' => 0.02, 'output' => 0.0],
        ],
    ],

    // USD per call of a tool the provider runs itself, by provider and tool name.
    'tools' => [
        'anthropic' => [
            'web_search' => 0.01,
        ],
    ],

];
