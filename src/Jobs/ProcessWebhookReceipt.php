<?php

namespace Luinuxscl\LnxWebhooks\Jobs;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Str;
use Luinuxscl\LnxWebhooks\Enums\ReceiptStatus;
use Luinuxscl\LnxWebhooks\Handlers\ReceivedWebhook;
use Luinuxscl\LnxWebhooks\Handlers\WebhookHandler;
use Luinuxscl\LnxWebhooks\Handlers\WebhookHandlerRegistry;
use Luinuxscl\LnxWebhooks\Models\WebhookReceipt;
use Throwable;

/**
 * Process one verified inbound webhook receipt through its registered module handler.
 */
class ProcessWebhookReceipt implements ShouldQueue
{
    use InteractsWithQueue, Queueable, SerializesModels;

    /**
     * One live attempt plus two retries.
     */
    public int $tries = 3;

    /**
     * Seconds to wait before each retry.
     *
     * @var array<int, int>
     */
    public array $backoff = [30, 120];

    public function __construct(
        public readonly int $receiptId,
    ) {}

    public function handle(): void
    {
        $receipt = WebhookReceipt::query()->with('source')->find($this->receiptId);

        if ($receipt === null || $receipt->status !== ReceiptStatus::Received) {
            return;
        }

        $receipt->forceFill(['attempts' => $receipt->attempts + 1])->save();

        $handlerClass = app(WebhookHandlerRegistry::class)->for($receipt->type);

        if ($handlerClass === null) {
            $receipt->forceFill([
                'status' => ReceiptStatus::Unhandled,
            ])->save();

            return;
        }

        $payload = $receipt->payload;

        $webhook = new ReceivedWebhook(
            source: $receipt->source->slug ?? '',
            messageId: $receipt->message_id,
            type: $receipt->type,
            timestamp: $this->resolveTimestamp($payload, $receipt),
            actor: $this->nullableArray($payload['actor'] ?? null),
            data: is_array($payload['data'] ?? null) ? $payload['data'] : [],
            changes: $this->nullableArray($payload['changes'] ?? null),
        );

        try {
            /** @var WebhookHandler $handler */
            $handler = app($handlerClass);
            $handler->handle($webhook);

            $receipt->forceFill([
                'status' => ReceiptStatus::Processed,
                'last_error' => null,
                'processed_at' => now(),
            ])->save();
        } catch (Throwable $exception) {
            $receipt->forceFill([
                'last_error' => Str::limit($exception->getMessage(), 1000, ''),
            ])->save();

            if (max($this->attempts(), $receipt->attempts) >= $this->tries) {
                $receipt->forceFill([
                    'status' => ReceiptStatus::Failed,
                ])->save();

                return;
            }

            throw $exception;
        }
    }

    public function failed(Throwable $exception): void
    {
        $receipt = WebhookReceipt::query()->find($this->receiptId);

        if ($receipt === null || $receipt->status !== ReceiptStatus::Received) {
            return;
        }

        $receipt->forceFill([
            'status' => ReceiptStatus::Failed,
            'last_error' => Str::limit($exception->getMessage(), 1000, ''),
        ])->save();
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function resolveTimestamp(array $payload, WebhookReceipt $receipt): CarbonImmutable
    {
        $raw = $payload['timestamp'] ?? null;

        if (is_string($raw) && $raw !== '') {
            try {
                return CarbonImmutable::parse($raw);
            } catch (Throwable) {
                // Fall back to the receipt creation timestamp below.
            }
        }

        return $receipt->created_at?->toImmutable() ?? CarbonImmutable::now();
    }

    /**
     * @return array<string, mixed>|null
     */
    private function nullableArray(mixed $value): ?array
    {
        return is_array($value) ? $value : null;
    }
}
