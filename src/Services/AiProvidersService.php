<?php

declare(strict_types=1);

namespace Noerd\Agents\Services;

use BackedEnum;

/**
 * Which AI providers an agent can run on: a text driver whose key is set in the environment.
 */
class AiProvidersService
{
    private const array TEXT_DRIVERS = [
        'anthropic', 'azure', 'bedrock', 'deepseek', 'gemini', 'groq', 'mistral', 'ollama', 'openai', 'openai-compatible', 'openrouter', 'xai',
    ];

    private const array DRIVERS_NEEDING_URL = ['azure', 'openai-compatible'];

    public function isAvailable(?string $name): bool
    {
        $config = $name === null || $name === '' ? null : (config('ai.providers')[$name] ?? null);

        return is_array($config) && $this->isConfigured($config);
    }

    /**
     * @param  array<string, mixed>  $config
     */
    private function isConfigured(array $config): bool
    {
        $driver = $this->driverOf($config);

        if ($driver === null) {
            return false;
        }

        if (in_array($driver, self::DRIVERS_NEEDING_URL, true) && blank($config['url'] ?? null)) {
            return false;
        }

        // Bedrock also signs with an AWS access key instead of a bearer token.
        if ($driver === 'bedrock') {
            return filled($config['key'] ?? null) || filled($config['access_key_id'] ?? null);
        }

        // Ollama ignores the key, but a key of any value says "this installation runs one".
        return filled($config['key'] ?? null);
    }

    /**
     * @param  array<string, mixed>  $config
     */
    private function driverOf(array $config): ?string
    {
        $driver = $config['driver'] ?? null;
        $driver = $driver instanceof BackedEnum ? (string) $driver->value : $driver;

        return is_string($driver) && in_array($driver, self::TEXT_DRIVERS, true) ? $driver : null;
    }
}
