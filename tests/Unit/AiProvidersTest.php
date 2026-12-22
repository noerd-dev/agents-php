<?php

declare(strict_types=1);

use Noerd\Agents\Services\AiProvidersService;
use Noerd\Agents\Tests\TestCase;

uses(TestCase::class);

beforeEach(function (): void {
    config(['ai.providers' => [
        'anthropic' => ['driver' => 'anthropic', 'key' => 'a-key'],
        'openai' => ['driver' => 'openai', 'key' => null],
        'ollama' => ['driver' => 'ollama', 'key' => '', 'url' => 'http://localhost:11434'],
        'azure' => ['driver' => 'azure', 'key' => 'az-key', 'url' => null],
        'eleven' => ['driver' => 'eleven', 'key' => 'audio-only'],
        'anthropic-eu' => ['driver' => 'anthropic', 'key' => 'eu-key'],
    ]]);
});

it('runs an agent only on a text provider whose key and URL are configured', function (?string $name, bool $available): void {
    expect(app(AiProvidersService::class)->isAvailable($name))->toBe($available);
})->with([
    'a key' => ['anthropic', true],
    'a second entry of the same driver' => ['anthropic-eu', true],
    'no key' => ['openai', false],
    'no URL' => ['azure', false],
    'no text driver' => ['eleven', false],
    'no such entry' => ['zz-gone', false],
    'no name' => [null, false],
]);

it('knows a local Ollama once a key is set for it', function (): void {
    expect(app(AiProvidersService::class)->isAvailable('ollama'))->toBeFalse();

    config(['ai.providers.ollama.key' => 'ollama']);

    expect(app(AiProvidersService::class)->isAvailable('ollama'))->toBeTrue();
});
