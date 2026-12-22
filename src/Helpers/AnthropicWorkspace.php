<?php

declare(strict_types=1);

namespace Noerd\Agents\Helpers;

/**
 * An organization-level Anthropic key is rejected unless every request carries the anthropic-workspace-id header.
 */
final class AnthropicWorkspace
{
    public static function applyHeader(?string $workspaceId): void
    {
        if ($workspaceId === null || mb_trim($workspaceId) === '') {
            return;
        }

        config([
            'ai.providers.anthropic.headers' => array_merge(
                (array) config('ai.providers.anthropic.headers', []),
                ['anthropic-workspace-id' => mb_trim($workspaceId)],
            ),
        ]);
    }
}
