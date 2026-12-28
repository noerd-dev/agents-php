<?php

declare(strict_types=1);

namespace Noerd\Agents\Helpers;

use Illuminate\Support\Facades\Log;
use Laravel\Ai\Responses\Data\ProviderToolCall;

/**
 * The cost of a call in USD from the price table (USD per million tokens).
 */
class AiPricing
{
    public static function calculate(
        ?string $provider,
        ?string $model,
        int $promptTokens,
        int $completionTokens,
    ): ?float {
        if (! $provider || ! $model) {
            return null;
        }

        $price = self::lookupPrice($provider, $model);

        if (! $price) {
            return null;
        }

        return self::cost($price, $promptTokens, $completionTokens);
    }

    /**
     * Falls back to the fallback price, so a model missing from the table never runs for free.
     */
    public static function charge(
        ?string $provider,
        ?string $model,
        int $promptTokens,
        int $completionTokens,
    ): ?float {
        $cost = self::calculate($provider, $model, $promptTokens, $completionTokens);

        if ($cost !== null) {
            return $cost;
        }

        // A model on the own hardware is billed by nobody, unless the project names a price.
        if ($provider !== null && (config('ai.providers')[$provider]['driver'] ?? null) === 'ollama') {
            return 0.0;
        }

        $fallback = config('noerd-agents.pricing.fallback');

        if (! is_array($fallback) || ! isset($fallback['input'], $fallback['output'])) {
            return null;
        }

        Log::warning('AI model missing from the price table, charged with the fallback price.', [
            'provider' => $provider,
            'model' => $model,
        ]);

        return self::cost(
            ['input' => (float) $fallback['input'], 'output' => (float) $fallback['output']],
            $promptTokens,
            $completionTokens,
        );
    }

    /**
     * @param  array<int, ProviderToolCall>  $calls
     */
    public static function toolFees(?string $provider, array $calls): float
    {
        $prices = self::prices('tools', $provider);
        $fees = 0.0;

        foreach ($calls as $call) {
            $name = $call->data['name'] ?? $call->type;

            // Anthropic reports the call (`server_tool_use`) and its result as blocks of their own.
            if (in_array($call->type, ['server_tool_use', $name], true) && is_numeric($prices[$name] ?? null)) {
                $fees += (float) $prices[$name];
            }
        }

        return $fees;
    }

    /**
     * A long prompt costs more on some models: `long` applies above its `above` prompt tokens.
     *
     * @param  array{input: float, output: float, long?: array{above: int, input: float, output: float}}  $price
     */
    private static function cost(array $price, int $promptTokens, int $completionTokens): float
    {
        if (isset($price['long']) && $promptTokens > $price['long']['above']) {
            $price = $price['long'];
        }

        return ($promptTokens / 1_000_000) * $price['input']
            + ($completionTokens / 1_000_000) * $price['output'];
    }

    /**
     * A dated or `latest` id has the price of its base id; another version never does.
     *
     * @return array{input: float, output: float, long?: array{above: int, input: float, output: float}}|null
     */
    private static function lookupPrice(string $provider, string $model): ?array
    {
        $prices = self::prices('models', $provider);

        return $prices[$model] ?? $prices[preg_replace('/-(latest|\d{8}|\d{4}-\d{2}-\d{2})$/', '', $model)] ?? null;
    }

    /**
     * The shipped prices of a provider, those of the project over them.
     */
    private static function prices(string $table, ?string $provider): array
    {
        static $shipped;

        $shipped ??= require __DIR__ . '/../../resources/prices.php';

        return array_replace(
            $shipped[$table][$provider ?? ''] ?? [],
            (array) config("noerd-agents.pricing.{$table}." . ($provider ?? '')),
        );
    }
}
