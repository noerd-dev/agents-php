<?php

declare(strict_types=1);

use Laravel\Ai\Responses\Data\ProviderToolCall;
use Noerd\Agents\Helpers\AiPricing;
use Noerd\Agents\Tests\TestCase;

uses(TestCase::class);

beforeEach(function (): void {
    config([
        'noerd-agents.pricing.models.zz' => [
            'zz-model' => ['input' => 1.0, 'output' => 4.0],
            'zz-model-max' => ['input' => 2.0, 'output' => 8.0],
            'zz-model-2' => ['input' => 3.0, 'output' => 12.0],
        ],
        'noerd-agents.pricing.fallback' => ['input' => 10.0, 'output' => 50.0],
    ]);
});

it('prices input and output tokens per million', function (int $promptTokens, int $completionTokens, float $cost): void {
    expect(AiPricing::calculate('zz', 'zz-model', $promptTokens, $completionTokens))->toBe($cost);
})->with([
    'input only' => [1_000_000, 0, 1.0],
    'output only' => [0, 1_000_000, 4.0],
    'both' => [250_000, 500_000, 2.25],
    'no tokens' => [0, 0, 0.0],
]);

it('takes the price of the base id for a dated model', function (string $model, float $cost): void {
    expect(AiPricing::calculate('zz', $model, 1_000_000, 0))->toBe($cost);
})->with([
    'a dashed date' => ['zz-model-2026-01-01', 1.0],
    'the latest' => ['zz-model-latest', 1.0],
    'the shorter id' => ['zz-model-20260101', 1.0],
    'the longer id' => ['zz-model-max-20260101', 2.0],
    'a version' => ['zz-model-2-20260101', 3.0],
]);

it('charges the whole request the long price above its number of prompt tokens', function (int $promptTokens, float $cost): void {
    config(['noerd-agents.pricing.models.zz.zz-long' => ['input' => 1.0, 'output' => 4.0, 'long' => ['above' => 100_000, 'input' => 2.0, 'output' => 8.0]]]);

    expect(AiPricing::calculate('zz', 'zz-long', $promptTokens, 1_000_000))->toBe($cost);
})->with([
    'up to it' => [100_000, 4.1],
    'above it' => [200_000, 8.4],
]);

it('knows no price for a provider or model missing from the table', function (?string $provider, ?string $model): void {
    expect(AiPricing::calculate($provider, $model, 1000, 1000))->toBeNull();
})->with([
    'unknown model' => ['zz', 'other-model'],
    'a model whose id only starts with the letters of a known one' => ['zz', 'zz-modelling'],
    'another version of a known one' => ['zz', 'zz-model-3'],
    'another variant of a known one' => ['zz', 'zz-model-mini'],
    'unknown provider' => ['zz-provider', 'zz-model'],
    'no provider' => [null, 'zz-model'],
    'no model' => ['zz', null],
]);

it('charges the fallback price for a model missing from the table', function (): void {
    expect(AiPricing::charge('zz', 'other-model', 1_000_000, 1_000_000))->toBe(60.0)
        ->and(AiPricing::charge(null, null, 1_000_000, 0))->toBe(10.0)
        ->and(AiPricing::charge('zz', 'zz-model', 1_000_000, 0))->toBe(1.0);
});

it('charges nothing for a local Ollama model unless the project names a price', function (): void {
    config([
        'ai.providers.zz-local' => ['driver' => 'ollama'],
        'ai.providers.zz-cloud' => ['driver' => 'openai'],
        'noerd-agents.pricing.models.zz-local' => ['zz-priced' => ['input' => 1.0, 'output' => 4.0]],
    ]);

    expect(AiPricing::charge('zz-local', 'any-model', 1_000_000, 1_000_000))->toBe(0.0)
        ->and(AiPricing::charge('zz-local', 'zz-priced', 1_000_000, 0))->toBe(1.0)
        ->and(AiPricing::charge('zz-cloud', 'any-model', 1_000_000, 0))->toBe(10.0);
});

it('charges the fee of every call of a priced provider tool', function (): void {
    config(['noerd-agents.pricing.tools.zz' => ['web_search' => 0.01]]);

    expect(AiPricing::toolFees('zz', [
        new ProviderToolCall('a', 'server_tool_use', ['name' => 'web_search']),
        new ProviderToolCall('a', 'web_search_tool_result', []),
        new ProviderToolCall('b', 'server_tool_use', ['name' => 'web_fetch']),
    ]))->toBe(0.01);
});

it('lays the prices of the project over the shipped ones', function (): void {
    $shipped = require dirname(__DIR__, 2) . '/resources/prices.php';
    [$changed, $kept] = array_keys($shipped['models']['anthropic']);

    config(['noerd-agents.pricing.models' => ['anthropic' => [
        $changed => ['input' => 123.0, 'output' => 0.0],
        'zz-own' => ['input' => 7.0, 'output' => 0.0],
    ]]]);

    expect(AiPricing::calculate('anthropic', $changed, 1_000_000, 0))->toBe(123.0)
        ->and(AiPricing::calculate('anthropic', 'zz-own', 1_000_000, 0))->toBe(7.0)
        ->and(AiPricing::calculate('anthropic', $kept, 10, 0))->toBe(10 / 1_000_000 * $shipped['models']['anthropic'][$kept]['input']);
});

it('ships a complete price for every model', function (): void {
    $shipped = require dirname(__DIR__, 2) . '/resources/prices.php';

    foreach (array_merge(...array_values($shipped['models'])) as $price) {
        expect($price)->toHaveKeys(['input', 'output'])
            ->and(array_keys($price['long'] ?? ['above' => 0, 'input' => 0, 'output' => 0]))->toBe(['above', 'input', 'output']);
    }
});
