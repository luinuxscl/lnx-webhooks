<?php

namespace Luinuxscl\LnxWebhooks\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Luinuxscl\LnxWebhooks\Enums\DeliveryStatus;
use Luinuxscl\LnxWebhooks\Models\WebhookDelivery;
use Luinuxscl\LnxWebhooks\Models\WebhookEndpoint;
use Luinuxscl\LnxWebhooks\Security\WebhookUrlGuard;
use Luinuxscl\LnxWebhooks\Security\WebhookUrlRejected;
use Luinuxscl\LnxWebhooks\Signing\StandardWebhookSigner;
use Luinuxscl\LnxWebhooks\Webhooks;

/**
 * Deliver one webhook with its Standard Webhooks signature and retry budget.
 *
 * One run is one HTTP attempt against the frozen payload of its delivery row.
 * Any 2xx closes the delivery as `succeeded` and resets the endpoint's failure
 * streak. `410 Gone` disables the endpoint on the spot. Any other outcome
 * throws while attempts remain, so the queue retries with the declared
 * backoff, and closes the delivery as `failed` on the last attempt — that
 * final failure is what increments the endpoint's consecutive failures, and
 * reaching `lnx-webhooks.max_consecutive_failures` disables the endpoint. The
 * SSRF guard runs before every send, not only at save time.
 */
class DeliverWebhook implements ShouldQueue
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
        public readonly int $deliveryId,
    ) {}

    public function handle(): void
    {
        $delivery = WebhookDelivery::query()->find($this->deliveryId);

        if ($delivery === null || $delivery->status !== DeliveryStatus::Pending) {
            return;
        }

        $delivery->forceFill(['attempts' => $delivery->attempts + 1])->save();

        $endpoint = $delivery->endpoint;

        if (app(Webhooks::class)->simulated()) {
            $delivery->forceFill([
                'status' => DeliveryStatus::Succeeded,
                'response_code' => 200,
                'last_error' => null,
                'duration_ms' => 0,
                'delivered_at' => now(),
            ])->save();

            $endpoint?->forceFill([
                'consecutive_failures' => 0,
                'last_error' => null,
                'last_delivered_at' => now(),
            ])->save();

            return;
        }

        if ($endpoint === null || ! $endpoint->is_active) {
            $this->fail($delivery, $endpoint, null, 'The endpoint is no longer active');

            return;
        }

        if ($delivery->attempts > $this->tries) {
            $this->fail($delivery, $endpoint, null, 'The delivery exhausted its retry budget');

            return;
        }

        try {
            $pinnedOptions = app(WebhookUrlGuard::class)->ensure($endpoint->url);
        } catch (WebhookUrlRejected $exception) {
            // A rejected destination will not heal within the retry window:
            // close the delivery and let the failure streak disable the
            // endpoint if it keeps pointing inside the network.
            $this->fail($delivery, $endpoint, null, $exception->getMessage());

            return;
        }

        $body = json_encode($delivery->payload);

        if ($body === false) {
            $this->fail($delivery, $endpoint, null, 'The payload could not be encoded to JSON');

            return;
        }

        $headers = app(StandardWebhookSigner::class)->headers(
            $endpoint->secret,
            $delivery->uuid,
            time(),
            $body,
        );

        $startedAt = microtime(true);

        try {
            $response = Http::timeout((int) config('lnx-webhooks.timeout', 10))
                ->withOptions(['curl' => $pinnedOptions])
                ->withHeaders($headers)
                ->withBody($body, 'application/json')
                ->post($endpoint->url);
        } catch (ConnectionException $exception) {
            $this->recordFailure(
                $delivery,
                $endpoint,
                null,
                $exception->getMessage(),
                $this->elapsed($startedAt)
            );

            return;
        }

        $durationMs = $this->elapsed($startedAt);

        if ($response->successful()) {
            $delivery->forceFill([
                'status' => DeliveryStatus::Succeeded,
                'response_code' => $response->status(),
                'last_error' => null,
                'duration_ms' => $durationMs,
                'delivered_at' => now(),
            ])->save();

            $endpoint->forceFill([
                'consecutive_failures' => 0,
                'last_error' => null,
                'last_delivered_at' => now(),
            ])->save();

            return;
        }

        if ($response->status() === 410) {
            // The receiver asked us to stop delivering, permanently and now.
            $delivery->forceFill([
                'status' => DeliveryStatus::Failed,
                'response_code' => 410,
                'last_error' => 'The receiver returned 410 Gone',
                'duration_ms' => $durationMs,
            ])->save();

            $endpoint->forceFill([
                'is_active' => false,
                'disabled_at' => now(),
                'last_error' => 'The receiver returned 410 Gone',
            ])->save();

            return;
        }

        $this->recordFailure(
            $delivery,
            $endpoint,
            $response->status(),
            $this->errorFrom($response),
            $durationMs
        );
    }

    /**
     * Record one failed attempt: keep the outcome on the delivery row, retry
     * while the budget allows, and close the delivery plus count the streak
     * on the last attempt.
     */
    private function recordFailure(
        WebhookDelivery $delivery,
        ?WebhookEndpoint $endpoint,
        ?int $responseCode,
        string $error,
        int $durationMs,
    ): void {
        $delivery->forceFill([
            'response_code' => $responseCode,
            'last_error' => $error,
            'duration_ms' => $durationMs,
        ])->save();

        if ($delivery->attempts < $this->tries) {
            throw new WebhookDeliveryFailed(
                "Delivery {$delivery->uuid} of {$delivery->type} failed: {$error}"
            );
        }

        $delivery->forceFill(['status' => DeliveryStatus::Failed])->save();

        if ($endpoint !== null) {
            $this->countEndpointFailure($endpoint, $error);
        }
    }

    /**
     * Close a delivery that will never be sent again.
     */
    private function fail(
        WebhookDelivery $delivery,
        ?WebhookEndpoint $endpoint,
        ?int $responseCode,
        string $error,
    ): void {
        $delivery->forceFill([
            'status' => DeliveryStatus::Failed,
            'response_code' => $responseCode,
            'last_error' => $error,
        ])->save();

        if ($endpoint !== null) {
            $this->countEndpointFailure($endpoint, $error);
        }
    }

    private function countEndpointFailure(WebhookEndpoint $endpoint, string $error): void
    {
        $failures = $endpoint->consecutive_failures + 1;
        $max = max(1, (int) config('lnx-webhooks.max_consecutive_failures', 20));

        $endpoint->forceFill([
            'consecutive_failures' => $failures,
            'last_error' => $error,
        ]);

        if ($failures >= $max) {
            $endpoint->forceFill([
                'is_active' => false,
                'disabled_at' => now(),
            ]);
        }

        $endpoint->save();
    }

    private function errorFrom(Response $response): string
    {
        $body = trim($response->body());

        return $body === ''
            ? "HTTP {$response->status()}"
            : "HTTP {$response->status()}: ".Str::limit($body, 200);
    }

    private function elapsed(float $startedAt): int
    {
        return max(0, (int) round((microtime(true) - $startedAt) * 1000));
    }
}
