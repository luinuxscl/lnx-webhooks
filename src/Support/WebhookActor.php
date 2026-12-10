<?php

namespace Luinuxscl\LnxWebhooks\Support;

/**
 * Immutable representation of the actor that triggered a webhook event.
 */
final readonly class WebhookActor
{
    private function __construct(
        public string $type,
        public int|string $id,
        public string $name,
    ) {}

    public static function user(int|string $id, string $name): self
    {
        return new self('user', $id, $name);
    }

    public static function client(string $id, string $name): self
    {
        return new self('client', $id, $name);
    }

    /**
     * @return array{type: string, id: int|string, name: string}
     */
    public function toArray(): array
    {
        return [
            'type' => $this->type,
            'id' => $this->id,
            'name' => $this->name,
        ];
    }
}
