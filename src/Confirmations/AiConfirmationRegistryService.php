<?php

declare(strict_types=1);

namespace Noerd\Agents\Confirmations;

use Illuminate\Contracts\Container\Container;
use InvalidArgumentException;

class AiConfirmationRegistryService
{
    /** @var array<string, class-string<AiConfirmationHandler>> */
    private array $handlers = [];

    public function __construct(private readonly Container $container) {}

    /**
     * @param  class-string<AiConfirmationHandler>  $handlerClass
     */
    public function register(string $handlerClass): void
    {
        $this->handlers[$handlerClass::type()] = $handlerClass;
    }

    public function has(string $type): bool
    {
        return isset($this->handlers[$type]);
    }

    public function handlerFor(string $type): AiConfirmationHandler
    {
        if (! $this->has($type)) {
            throw new InvalidArgumentException("No AI confirmation handler registered for type [{$type}].");
        }

        return $this->container->make($this->handlers[$type]);
    }

    /**
     * @return array<string, string>
     */
    public function types(?string $scope = null): array
    {
        $types = [];

        foreach ($this->handlers as $type => $handlerClass) {
            if ($scope !== null && $handlerClass::scope() !== $scope) {
                continue;
            }

            $types[$type] = $this->container->make($handlerClass)->label();
        }

        return $types;
    }
}
