<?php

namespace Luinuxscl\LnxWebhooks\Handlers;

use Carbon\CarbonImmutable;

/**
 * Normalized inbound webhook payload passed to a module's handler.
 */
final readonly class ReceivedWebhook
{
    /**
     * @param  array<string, mixed>|null  $actor
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>|null  $changes
     */
    public function __construct(
        public string $source,
        public string $messageId,
        public string $type,
        public CarbonImmutable $timestamp,
        public ?array $actor,
        public array $data,
        public ?array $changes,
    ) {}
}
