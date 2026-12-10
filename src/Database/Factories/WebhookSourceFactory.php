<?php

namespace Luinuxscl\LnxWebhooks\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Luinuxscl\LnxWebhooks\Models\WebhookSource;
use Luinuxscl\LnxWebhooks\Signing\StandardWebhookSigner;

/**
 * @extends Factory<WebhookSource>
 */
class WebhookSourceFactory extends Factory
{
    protected $model = WebhookSource::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'slug' => fake()->unique()->slug(2),
            'name' => fake()->company(),
            'secret' => app(StandardWebhookSigner::class)->generateSecret(),
            'events' => ['customer.created'],
            'is_active' => true,
            'last_received_at' => null,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => [
            'is_active' => false,
        ]);
    }
}
