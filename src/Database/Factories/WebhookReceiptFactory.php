<?php

namespace Luinuxscl\LnxWebhooks\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use Luinuxscl\LnxWebhooks\Enums\ReceiptStatus;
use Luinuxscl\LnxWebhooks\Models\WebhookReceipt;
use Luinuxscl\LnxWebhooks\Models\WebhookSource;

/**
 * @extends Factory<WebhookReceipt>
 */
class WebhookReceiptFactory extends Factory
{
    protected $model = WebhookReceipt::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $type = 'customer.created';

        return [
            'source_id' => WebhookSource::factory(),
            'message_id' => 'msg_'.Str::uuid()->toString(),
            'type' => $type,
            'payload' => [
                'type' => $type,
                'timestamp' => now()->toIso8601String(),
                'version' => 1,
                'actor' => null,
                'data' => [],
                'changes' => null,
            ],
            'status' => ReceiptStatus::Received,
            'attempts' => 0,
            'last_error' => null,
            'processed_at' => null,
        ];
    }

    public function processed(): static
    {
        return $this->state(fn (): array => [
            'status' => ReceiptStatus::Processed,
            'attempts' => 1,
            'processed_at' => now(),
        ]);
    }

    public function failed(): static
    {
        return $this->state(fn (): array => [
            'status' => ReceiptStatus::Failed,
            'attempts' => 3,
            'last_error' => 'Handler execution failed',
        ]);
    }

    public function unhandled(): static
    {
        return $this->state(fn (): array => [
            'status' => ReceiptStatus::Unhandled,
            'attempts' => 1,
        ]);
    }
}
