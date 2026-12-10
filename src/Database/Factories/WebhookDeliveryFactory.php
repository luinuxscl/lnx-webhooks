<?php

namespace Luinuxscl\LnxWebhooks\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Luinuxscl\LnxWebhooks\Enums\DeliveryStatus;
use Luinuxscl\LnxWebhooks\Models\WebhookDelivery;
use Luinuxscl\LnxWebhooks\Models\WebhookEndpoint;

/**
 * @extends Factory<WebhookDelivery>
 */
class WebhookDeliveryFactory extends Factory
{
    protected $model = WebhookDelivery::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $type = 'contact.created';

        return [
            'endpoint_id' => WebhookEndpoint::factory(),
            'type' => $type,
            'payload' => [
                'type' => $type,
                'timestamp' => now()->toIso8601String(),
                'version' => 1,
                'actor' => null,
                'data' => [],
                'changes' => null,
            ],
            'status' => DeliveryStatus::Pending,
            'attempts' => 0,
            'response_code' => null,
            'last_error' => null,
            'duration_ms' => null,
            'delivered_at' => null,
        ];
    }

    public function succeeded(): static
    {
        return $this->state(fn (): array => [
            'status' => DeliveryStatus::Succeeded,
            'attempts' => 1,
            'response_code' => 200,
            'duration_ms' => fake()->numberBetween(50, 900),
            'delivered_at' => now(),
        ]);
    }

    public function failed(): static
    {
        return $this->state(fn (): array => [
            'status' => DeliveryStatus::Failed,
            'attempts' => 3,
            'response_code' => 500,
            'last_error' => 'Internal Server Error',
        ]);
    }
}
