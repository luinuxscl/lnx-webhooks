<?php

use Carbon\CarbonInterface;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\Http;
use Luinuxscl\LnxWebhooks\Enums\DeliveryStatus;
use Luinuxscl\LnxWebhooks\Jobs\DeliverWebhook;
use Luinuxscl\LnxWebhooks\Jobs\WebhookDeliveryFailed;
use Luinuxscl\LnxWebhooks\Models\WebhookDelivery;
use Luinuxscl\LnxWebhooks\Models\WebhookEndpoint;
use Luinuxscl\LnxWebhooks\Security\WebhookUrlGuard;
use Luinuxscl\LnxWebhooks\Signing\StandardWebhookSigner;
use Luinuxscl\LnxWebhooks\Webhooks;

beforeEach(function (): void {
    config([
        'lnx-webhooks.allow_private' => true,
        'lnx-webhooks.timeout' => 10,
        'lnx-webhooks.max_consecutive_failures' => 20,
    ]);
});

afterEach(function (): void {
    app(Webhooks::class)->simulateWhen(fn (): bool => false);
});

it('sends standard webhook headers that verify with the endpoint secret', function () {
    Http::fake(['*' => Http::response('', 200)]);

    $endpoint = WebhookEndpoint::factory()->create([
        'url' => 'https://hooks.integrations.example/hook',
        'consecutive_failures' => 3,
    ]);

    $delivery = WebhookDelivery::factory()->create([
        'endpoint_id' => $endpoint->id,
        'type' => 'contact.created',
    ]);

    (new DeliverWebhook($delivery->id))->handle();

    $signer = app(StandardWebhookSigner::class);

    Http::assertSent(function (HttpClientRequest $request) use ($delivery, $endpoint, $signer): bool {
        $id = $request->header('webhook-id')[0] ?? null;
        $timestamp = $request->header('webhook-timestamp')[0] ?? null;
        $signature = $request->header('webhook-signature')[0] ?? null;

        $signer->verify($endpoint->secret, $request->body(), $id, $timestamp, $signature);

        return $request->url() === 'https://hooks.integrations.example/hook'
            && $id === $delivery->uuid
            && ! $request->hasHeader('X-LikeCRM-Event')
            && ! $request->hasHeader('X-LikeCRM-Delivery')
            && ! $request->hasHeader('X-LikeCRM-Signature')
            && json_decode($request->body(), true) === $delivery->payload;
    });

    $fresh = $delivery->fresh();
    $freshEndpoint = $endpoint->fresh();

    expect($fresh->status)->toBe(DeliveryStatus::Succeeded)
        ->and($fresh->response_code)->toBe(200)
        ->and($fresh->attempts)->toBe(1)
        ->and($fresh->last_error)->toBeNull()
        ->and($fresh->delivered_at)->toBeInstanceOf(CarbonInterface::class)
        ->and($freshEndpoint->consecutive_failures)->toBe(0)
        ->and($freshEndpoint->last_error)->toBeNull()
        ->and($freshEndpoint->last_delivered_at)->toBeInstanceOf(CarbonInterface::class);
});

it('signs with the endpoint secret and url current at send time', function () {
    Http::fake(['*' => Http::response('', 200)]);

    $signer = app(StandardWebhookSigner::class);

    $endpoint = WebhookEndpoint::factory()->create([
        'url' => 'https://old.integrations.example/hook',
        'secret' => $signer->generateSecret(),
    ]);

    $delivery = WebhookDelivery::factory()->create([
        'endpoint_id' => $endpoint->id,
    ]);

    $newSecret = $signer->generateSecret();
    $endpoint->forceFill([
        'url' => 'https://new.integrations.example/hook',
        'secret' => $newSecret,
    ])->save();

    (new DeliverWebhook($delivery->id))->handle();

    Http::assertSent(function (HttpClientRequest $request) use ($delivery, $newSecret, $signer): bool {
        $id = $request->header('webhook-id')[0] ?? null;
        $timestamp = $request->header('webhook-timestamp')[0] ?? null;
        $signature = $request->header('webhook-signature')[0] ?? null;

        $signer->verify($newSecret, $request->body(), $id, $timestamp, $signature);

        return $request->url() === 'https://new.integrations.example/hook'
            && $id === $delivery->uuid;
    });

    expect($delivery->fresh()->status)->toBe(DeliveryStatus::Succeeded);
});

it('fails a pending delivery without sending when the endpoint was deactivated', function () {
    Http::fake();

    $endpoint = WebhookEndpoint::factory()->create([
        'is_active' => true,
    ]);

    $delivery = WebhookDelivery::factory()->create([
        'endpoint_id' => $endpoint->id,
    ]);

    $endpoint->forceFill(['is_active' => false])->save();

    (new DeliverWebhook($delivery->id))->handle();

    Http::assertNothingSent();

    expect($delivery->fresh()->status)->toBe(DeliveryStatus::Failed)
        ->and($delivery->fresh()->last_error)->toBe('The endpoint is no longer active');
});

it('retries failed deliveries and disables the endpoint after 20 consecutive failures', function () {
    Http::fake(['*' => Http::response('boom', 500)]);

    $endpoint = WebhookEndpoint::factory()->create([
        'url' => 'https://hooks.integrations.example/hook',
    ]);

    $delivery = WebhookDelivery::factory()->create([
        'endpoint_id' => $endpoint->id,
        'type' => 'contact.updated',
    ]);

    expect(fn () => (new DeliverWebhook($delivery->id))->handle())
        ->toThrow(WebhookDeliveryFailed::class);

    expect($delivery->fresh()->attempts)->toBe(1)
        ->and($delivery->fresh()->status)->toBe(DeliveryStatus::Pending)
        ->and($delivery->fresh()->response_code)->toBe(500)
        ->and($delivery->fresh()->last_error)->toBe('HTTP 500: boom')
        ->and($endpoint->fresh()->consecutive_failures)->toBe(0);

    $delivery->forceFill(['attempts' => 2])->save();

    (new DeliverWebhook($delivery->id))->handle();

    expect($delivery->fresh()->attempts)->toBe(3)
        ->and($delivery->fresh()->status)->toBe(DeliveryStatus::Failed)
        ->and($endpoint->fresh()->consecutive_failures)->toBe(1)
        ->and($endpoint->fresh()->is_active)->toBeTrue();

    $endpoint->forceFill(['consecutive_failures' => 19])->save();

    $final = WebhookDelivery::factory()->create([
        'endpoint_id' => $endpoint->id,
        'attempts' => 2,
    ]);

    (new DeliverWebhook($final->id))->handle();

    expect($endpoint->fresh()->consecutive_failures)->toBe(20)
        ->and($endpoint->fresh()->is_active)->toBeFalse()
        ->and($endpoint->fresh()->disabled_at)->toBeInstanceOf(CarbonInterface::class)
        ->and($endpoint->fresh()->last_error)->toBe('HTTP 500: boom')
        ->and($final->fresh()->status)->toBe(DeliveryStatus::Failed);
});

it('records connection exceptions and retries until attempts are exhausted', function () {
    Http::fake(fn () => throw new ConnectionException('Connection timed out'));

    $endpoint = WebhookEndpoint::factory()->create([
        'url' => 'https://hooks.integrations.example/hook',
    ]);

    $delivery = WebhookDelivery::factory()->create([
        'endpoint_id' => $endpoint->id,
    ]);

    expect(fn () => (new DeliverWebhook($delivery->id))->handle())
        ->toThrow(WebhookDeliveryFailed::class);

    expect($delivery->fresh()->attempts)->toBe(1)
        ->and($delivery->fresh()->status)->toBe(DeliveryStatus::Pending)
        ->and($delivery->fresh()->response_code)->toBeNull()
        ->and($delivery->fresh()->last_error)->toBe('Connection timed out');

    $delivery->forceFill(['attempts' => 2])->save();

    (new DeliverWebhook($delivery->id))->handle();

    expect($delivery->fresh()->status)->toBe(DeliveryStatus::Failed)
        ->and($endpoint->fresh()->consecutive_failures)->toBe(1);
});

it('disables the endpoint immediately when the receiver responds 410', function () {
    Http::fake(['*' => Http::response('', 410)]);

    $endpoint = WebhookEndpoint::factory()->create([
        'url' => 'https://hooks.integrations.example/hook',
    ]);

    $delivery = WebhookDelivery::factory()->create([
        'endpoint_id' => $endpoint->id,
    ]);

    (new DeliverWebhook($delivery->id))->handle();

    expect($delivery->fresh()->status)->toBe(DeliveryStatus::Failed)
        ->and($delivery->fresh()->response_code)->toBe(410)
        ->and($delivery->fresh()->attempts)->toBe(1)
        ->and($delivery->fresh()->last_error)->toBe('The receiver returned 410 Gone')
        ->and($endpoint->fresh()->is_active)->toBeFalse()
        ->and($endpoint->fresh()->disabled_at)->toBeInstanceOf(CarbonInterface::class)
        ->and($endpoint->fresh()->last_error)->toBe('The receiver returned 410 Gone');
});

it('closes simulated deliveries as succeeded without any HTTP attempt', function () {
    Http::fake();

    app(Webhooks::class)->simulateWhen(fn (): bool => true);

    $delivery = WebhookDelivery::factory()->create();

    (new DeliverWebhook($delivery->id))->handle();

    $fresh = $delivery->fresh();

    expect($fresh->status)->toBe(DeliveryStatus::Succeeded)
        ->and($fresh->attempts)->toBe(1)
        ->and($fresh->response_code)->toBe(200)
        ->and($fresh->last_error)->toBeNull()
        ->and($fresh->delivered_at)->not->toBeNull()
        ->and($fresh->endpoint->consecutive_failures)->toBe(0);

    Http::assertNothingSent();
});

it('rejects unsafe destinations before sending', function () {
    config(['lnx-webhooks.allow_private' => false]);
    Http::fake();

    $endpoint = WebhookEndpoint::factory()->create([
        'url' => 'https://10.0.0.7/hook',
    ]);

    $delivery = WebhookDelivery::factory()->create([
        'endpoint_id' => $endpoint->id,
    ]);

    (new DeliverWebhook($delivery->id))->handle();

    expect($delivery->fresh()->status)->toBe(DeliveryStatus::Failed)
        ->and($delivery->fresh()->attempts)->toBe(1)
        ->and($delivery->fresh()->last_error)->toContain('private address');

    Http::assertNothingSent();
});

it('resolves the destination only once per delivery', function () {
    config(['lnx-webhooks.allow_private' => false]);
    Http::fake(['*' => Http::response('', 200)]);

    $guard = new class extends WebhookUrlGuard
    {
        public int $calls = 0;

        protected function resolve(string $host): array
        {
            $this->calls++;

            return ['93.184.216.34'];
        }
    };
    app()->instance(WebhookUrlGuard::class, $guard);

    $endpoint = WebhookEndpoint::factory()->create([
        'url' => 'https://hooks.example.com/in',
    ]);

    $delivery = WebhookDelivery::factory()->create([
        'endpoint_id' => $endpoint->id,
    ]);

    (new DeliverWebhook($delivery->id))->handle();

    expect($guard->calls)->toBe(1)
        ->and($delivery->fresh()->status)->toBe(DeliveryStatus::Succeeded);
});
