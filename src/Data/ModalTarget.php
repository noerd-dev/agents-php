<?php

declare(strict_types=1);

namespace Noerd\Agents\Data;

use Illuminate\Support\Facades\Route;

/**
 * Where a confirmation handler sends the reviewer: a route with its arguments, opened as a modal.
 */
final readonly class ModalTarget
{
    /**
     * @param  array<string, mixed>  $arguments
     */
    public function __construct(
        public string $route,
        public array $arguments = [],
        public ?string $label = null,
    ) {}

    public static function review(int $confirmationId): self
    {
        return new self(route: 'noerd-agents.ai-confirmations.edit', arguments: ['modelId' => $confirmationId]);
    }

    /**
     * Null when the route is not registered (its module is not installed).
     */
    public function url(): ?string
    {
        return Route::has($this->route) ? route($this->route, $this->arguments, absolute: false) : null;
    }
}
