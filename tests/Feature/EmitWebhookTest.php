<?php

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Luinuxscl\LnxWebhooks\Enums\DeliveryStatus;
use Luinuxscl\LnxWebhooks\Events\WebhookEventRegistry;
use Luinuxscl\LnxWebhooks\Jobs\DeliverWebhook;
use Luinuxscl\LnxWebhooks\Models\WebhookDelivery;
use Luinuxscl\LnxWebhooks\Models\WebhookEndpoint;
use Luinuxscl\LnxWebhooks\Support\WebhookActor;
use Luinuxscl\LnxWebhooks\Webhooks;

beforeEach(function (): void {
    Queue::fake();

    app(WebhookEventRegistry::class)->register('test', [
        'contact.created' => ['label' => 'Contacto creado'],
    ]);

    config(['lnx-webhooks.enabled' => true]);
});

it('does nothing when disabled', function () {
    config(['lnx-webhooks.enabled' => false]);

    WebhookEndpoint::factory()->create([
        'events' => ['contact.created'],
    ]);

    app(Webhooks::class)->dispatch('contact.created', ['id' => 1]);

    expect(WebhookDelivery::query()->count())->toBe(0);
    Queue::assertNothingPushed();
});

it('queues one delivery per subscribed active endpoint', function () {
    $subscribedActive = WebhookEndpoint::factory()->create([
        'events' => ['contact.created'],
    ]);

    WebhookEndpoint::factory()->inactive()->create([
        'events' => ['contact.created'],
    ]);

    WebhookEndpoint::factory()->create([
        'events' => ['company.created'],
    ]);

    app(Webhooks::class)->dispatch('contact.created', ['id' => 1]);

    $deliveries = WebhookDelivery::query()->get();

    expect($deliveries)->toHaveCount(1)
        ->and($deliveries->first()->endpoint_id)->toBe($subscribedActive->id)
        ->and($deliveries->first()->status)->toBe(DeliveryStatus::Pending);

    Queue::assertPushed(DeliverWebhook::class, 1);
    Queue::assertPushed(DeliverWebhook::class, fn (DeliverWebhook $job): bool => $job->deliveryId === $deliveries->first()->id);
});

it('freezes the standard payload', function () {
    $endpoint = WebhookEndpoint::factory()->create([
        'events' => ['contact.created'],
    ]);

    $occurredAt = CarbonImmutable::parse('2026-12-10T12:00:00+00:00');
    $actor = WebhookActor::user(7, 'Luis');
    $data = ['id' => 42, 'name' => 'Ada'];
    $changes = ['name' => ['old' => 'A', 'new' => 'Ada']];

    app(Webhooks::class)->dispatch('contact.created', $data, $actor, $changes, $occurredAt);

    $delivery = WebhookDelivery::query()->where('endpoint_id', $endpoint->id)->firstOrFail();

    expect($delivery->uuid)->not->toBeEmpty()
        ->and($delivery->type)->toBe('contact.created')
        ->and($delivery->status)->toBe(DeliveryStatus::Pending)
        ->and($delivery->payload)->toBe([
            'type' => 'contact.created',
            'timestamp' => '2026-12-10T12:00:00+00:00',
            'version' => 1,
            'actor' => [
                'type' => 'user',
                'id' => 7,
                'name' => 'Luis',
            ],
            'data' => $data,
            'changes' => $changes,
        ]);
});

it('rejects unregistered types', function () {
    config(['lnx-webhooks.enabled' => false]);

    expect(fn () => app(Webhooks::class)->dispatch('unknown.event', []))
        ->toThrow(InvalidArgumentException::class);
});

it('does not queue when the surrounding transaction rolls back', function () {
    WebhookEndpoint::factory()->create([
        'events' => ['contact.created'],
    ]);

    try {
        DB::transaction(function (): void {
            app(Webhooks::class)->dispatch('contact.created', ['id' => 1]);

            throw new RuntimeException('Simulated rollback');
        });
    } catch (RuntimeException) {
        // Expected rollback trigger.
    }

    expect(WebhookDelivery::query()->count())->toBe(0);
    Queue::assertNothingPushed();
});

it('pings an endpoint regardless of its subscriptions', function () {
    config(['lnx-webhooks.enabled' => false]);

    $endpoint = WebhookEndpoint::factory()->inactive()->create([
        'events' => [],
    ]);

    $delivery = app(Webhooks::class)->ping($endpoint, WebhookActor::user(7, 'Luis'));

    expect($delivery->exists)->toBeTrue()
        ->and($delivery->type)->toBe('webhook.ping')
        ->and($delivery->status)->toBe(DeliveryStatus::Pending)
        ->and($delivery->payload['type'])->toBe('webhook.ping')
        ->and($delivery->payload['version'])->toBe(1)
        ->and($delivery->payload['actor'])->toBe([
            'type' => 'user',
            'id' => 7,
            'name' => 'Luis',
        ])
        ->and($delivery->payload['data'])->toBe([
            'endpoint_id' => $endpoint->id,
            'message' => 'ping',
        ])
        ->and($delivery->payload['changes'])->toBeNull();

    Queue::assertPushed(DeliverWebhook::class, 1);
    Queue::assertPushed(DeliverWebhook::class, fn (DeliverWebhook $job): bool => $job->deliveryId === $delivery->id);
});

it('generates a whsec secret when none is given', function () {
    $endpoint = WebhookEndpoint::query()->create([
        'url' => 'https://example.com/webhooks',
        'events' => ['contact.created'],
    ]);

    expect($endpoint->secret)->toStartWith('whsec_');

    $decoded = base64_decode(substr($endpoint->secret, 6), true);

    expect($decoded)->not->toBeFalse()
        ->and(strlen((string) $decoded))->toBe(32);
});

it('serializes client actors', function () {
    expect(WebhookActor::client('abc', 'Portal')->toArray())->toBe([
        'type' => 'client',
        'id' => 'abc',
        'name' => 'Portal',
    ]);
});
