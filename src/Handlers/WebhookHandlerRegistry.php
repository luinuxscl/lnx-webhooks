<?php

namespace Luinuxscl\LnxWebhooks\Handlers;

use InvalidArgumentException;

/**
 * In-memory catalog mapping inbound webhook event types to module handlers.
 */
class WebhookHandlerRegistry
{
    private const TYPE_PATTERN = '/^[a-z0-9_]+(\.[a-z0-9_]+)+\z/';

    /**
     * @var array<string, array{package: string, handler: class-string<WebhookHandler>}>
     */
    private array $handlers = [];

    /**
     * Register a handler class for an inbound webhook event type.
     *
     * @param  class-string<WebhookHandler>  $handler
     *
     * @throws InvalidArgumentException when the package, type, or handler is invalid, or when another package already owns the type
     */
    public function on(string $package, string $type, string $handler): void
    {
        if (trim($package) === '') {
            throw new InvalidArgumentException('The package key must be a non-empty string.');
        }

        if (preg_match(self::TYPE_PATTERN, $type) !== 1) {
            throw new InvalidArgumentException(
                "Webhook event type [{$type}] must match ^[a-z0-9_]+(\.[a-z0-9_]+)+$."
            );
        }

        if (! class_exists($handler) || ! is_subclass_of($handler, WebhookHandler::class)) {
            throw new InvalidArgumentException(
                "Webhook handler [{$handler}] must implement ".WebhookHandler::class.'.'
            );
        }

        if (isset($this->handlers[$type]) && $this->handlers[$type]['package'] !== $package) {
            throw new InvalidArgumentException(
                "Webhook handler for [{$type}] is already registered by package [{$this->handlers[$type]['package']}]."
            );
        }

        $this->handlers[$type] = [
            'package' => $package,
            'handler' => $handler,
        ];
    }

    /**
     * Resolve the registered handler class for a webhook event type.
     *
     * @return class-string<WebhookHandler>|null
     */
    public function for(string $type): ?string
    {
        return $this->handlers[$type]['handler'] ?? null;
    }

    public function has(string $type): bool
    {
        return isset($this->handlers[$type]);
    }

    /**
     * Every registered handler mapping, sorted by event type.
     *
     * @return array<string, array{package: string, handler: class-string<WebhookHandler>}>
     */
    public function all(): array
    {
        $handlers = $this->handlers;
        ksort($handlers);

        return $handlers;
    }
}
