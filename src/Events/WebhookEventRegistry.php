<?php

namespace Luinuxscl\LnxWebhooks\Events;

use InvalidArgumentException;

/**
 * In-memory catalog of webhook event types declared by installed modules.
 */
class WebhookEventRegistry
{
    private const TYPE_PATTERN = '/^[a-z0-9_]+(\.[a-z0-9_]+)+\z/';

    /**
     * @var array<string, array{package: string, label: string, description: ?string}>
     */
    private array $events = [];

    /**
     * Register webhook events declared by a package.
     *
     * @param  array<string, array{label: string, description?: ?string}>  $events
     *
     * @throws InvalidArgumentException when the package, event type, or label is invalid, or when another package already owns the type
     */
    public function register(string $package, array $events): void
    {
        if (trim($package) === '') {
            throw new InvalidArgumentException('The package key must be a non-empty string.');
        }

        $validated = [];

        foreach ($events as $type => $definition) {
            if (preg_match(self::TYPE_PATTERN, $type) !== 1) {
                throw new InvalidArgumentException(
                    "Webhook event type [{$type}] must match ^[a-z0-9_]+(\.[a-z0-9_]+)+$."
                );
            }

            $label = $definition['label'];

            if (trim($label) === '') {
                throw new InvalidArgumentException(
                    "Webhook event [{$type}] must declare a non-empty label."
                );
            }

            if (isset($this->events[$type]) && $this->events[$type]['package'] !== $package) {
                throw new InvalidArgumentException(
                    "Webhook event [{$type}] is already registered by package [{$this->events[$type]['package']}]."
                );
            }

            $validated[$type] = [
                'package' => $package,
                'label' => $label,
                'description' => $definition['description'] ?? null,
            ];
        }

        foreach ($validated as $type => $entry) {
            $this->events[$type] = $entry;
        }
    }

    public function has(string $type): bool
    {
        return isset($this->events[$type]);
    }

    /**
     * Every registered webhook event, sorted by type.
     *
     * @return array<string, array{package: string, label: string, description: ?string}>
     */
    public function all(): array
    {
        $events = $this->events;
        ksort($events);

        return $events;
    }

    /**
     * Registered webhook events that endpoints may subscribe to (excludes webhook.ping).
     *
     * @return array<string, array{package: string, label: string, description: ?string}>
     */
    public function subscribable(): array
    {
        $events = $this->all();
        unset($events['webhook.ping']);

        return $events;
    }
}
