<?php

namespace Luinuxscl\LnxWebhooks;

use Carbon\CarbonInterface;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Luinuxscl\LnxWebhooks\Enums\DeliveryStatus;
use Luinuxscl\LnxWebhooks\Events\WebhookEventRegistry;
use Luinuxscl\LnxWebhooks\Jobs\DeliverWebhook;
use Luinuxscl\LnxWebhooks\Models\WebhookDelivery;
use Luinuxscl\LnxWebhooks\Models\WebhookEndpoint;
use Luinuxscl\LnxWebhooks\Support\WebhookActor;

/**
 * Emits outbound webhook deliveries for registered domain events and test pings.
 */
class Webhooks
{
    /**
     * @var (Closure(): bool)|null
     */
    private ?Closure $simulateCallback = null;

    public function __construct(
        private readonly WebhookEventRegistry $events,
    ) {}

    /**
     * Queue one pending delivery per active endpoint subscribed to the event type.
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>|null  $changes
     */
    public function dispatch(
        string $type,
        array $data,
        ?WebhookActor $actor = null,
        ?array $changes = null,
        ?CarbonInterface $occurredAt = null,
    ): void {
        if (! $this->events->has($type)) {
            throw new InvalidArgumentException("Webhook event [{$type}] is not registered.");
        }

        if (! (bool) config('lnx-webhooks.enabled')) {
            return;
        }

        $endpoints = WebhookEndpoint::query()
            ->active()
            ->orderBy('id')
            ->get()
            ->filter(fn (WebhookEndpoint $endpoint): bool => in_array($type, $endpoint->events ?? [], true));

        if ($endpoints->isEmpty()) {
            return;
        }

        $payload = [
            'type' => $type,
            'timestamp' => $occurredAt?->toIso8601String() ?? now()->toIso8601String(),
            'version' => 1,
            'actor' => $actor?->toArray(),
            'data' => $data,
            'changes' => $changes,
        ];

        foreach ($endpoints as $endpoint) {
            $delivery = WebhookDelivery::query()->create([
                'endpoint_id' => $endpoint->getKey(),
                'uuid' => Str::uuid()->toString(),
                'type' => $type,
                'payload' => $payload,
                'status' => DeliveryStatus::Pending,
                'attempts' => 0,
            ]);

            DB::afterCommit(fn () => DeliverWebhook::dispatch($delivery->getKey()));
        }
    }

    /**
     * Queue a `webhook.ping` test delivery for a single endpoint regardless of
     * its subscriptions, active status, or the global enabled flag.
     */
    public function ping(WebhookEndpoint $endpoint, WebhookActor $actor): WebhookDelivery
    {
        $delivery = WebhookDelivery::query()->create([
            'endpoint_id' => $endpoint->getKey(),
            'uuid' => Str::uuid()->toString(),
            'type' => 'webhook.ping',
            'payload' => [
                'type' => 'webhook.ping',
                'timestamp' => now()->toIso8601String(),
                'version' => 1,
                'actor' => $actor->toArray(),
                'data' => [
                    'endpoint_id' => $endpoint->getKey(),
                    'message' => 'ping',
                ],
                'changes' => null,
            ],
            'status' => DeliveryStatus::Pending,
            'attempts' => 0,
        ]);

        DB::afterCommit(fn () => DeliverWebhook::dispatch($delivery->getKey()));

        return $delivery;
    }

    /**
     * Register a callback deciding whether deliveries should be simulated instead of sent.
     *
     * @param  Closure(): bool  $callback
     */
    public function simulateWhen(Closure $callback): void
    {
        $this->simulateCallback = $callback;
    }

    public function simulated(): bool
    {
        return $this->simulateCallback !== null && (bool) ($this->simulateCallback)();
    }
}
