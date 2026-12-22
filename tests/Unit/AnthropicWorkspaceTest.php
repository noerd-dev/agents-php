<?php

declare(strict_types=1);

use Noerd\Agents\Helpers\AnthropicWorkspace;
use Noerd\Agents\Tests\TestCase;

uses(TestCase::class);

it('adds the workspace header to the Anthropic provider and keeps the other headers', function (): void {
    config(['ai.providers.anthropic.headers' => ['x-other' => '1']]);

    AnthropicWorkspace::applyHeader(' wrkspc_123 ');

    expect(config('ai.providers.anthropic.headers'))->toBe([
        'x-other' => '1',
        'anthropic-workspace-id' => 'wrkspc_123',
    ]);
});

it('leaves the provider untouched without a workspace', function (): void {
    config(['ai.providers.anthropic.headers' => null]);

    AnthropicWorkspace::applyHeader('');
    AnthropicWorkspace::applyHeader(null);

    expect(config('ai.providers.anthropic.headers'))->toBeNull();
});
