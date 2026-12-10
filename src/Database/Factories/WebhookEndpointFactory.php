<?php

namespace Luinuxscl\LnxWebhooks\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Luinuxscl\LnxWebhooks\Models\WebhookEndpoint;
use Luinuxscl\LnxWebhooks\Signing\StandardWebhookSigner;

/**
 * @extends Factory<WebhookEndpoint>
 */
class WebhookEndpointFactory extends Factory
{
    protected $model = WebhookEndpoint::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'url' => 'https://hooks.'.fake()->domainName(),
            'description' => null,
            'secret' => app(StandardWebhookSigner::class)->generateSecret(),
            'events' => ['contact.created'],
            'is_active' => true,
            'consecutive_failures' => 0,
            'last_error' => null,
            'last_delivered_at' => null,
            'disabled_at' => null,
            'created_by' => null,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => [
            'is_active' => false,
        ]);
    }

    /**
     * An endpoint that disabled itself after too many consecutive failures.
     */
    public function failing(): static
    {
        return $this->state(fn (): array => [
            'is_active' => false,
            'consecutive_failures' => (int) config('lnx-webhooks.max_consecutive_failures', 20),
            'last_error' => 'Connection timed out',
            'disabled_at' => now(),
        ]);
    }
}
