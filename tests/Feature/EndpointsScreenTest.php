<?php

use App\Models\User;
use Carbon\CarbonInterface;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Luinuxscl\LnxWebhooks\Enums\DeliveryStatus;
use Luinuxscl\LnxWebhooks\Events\WebhookEventRegistry;
use Luinuxscl\LnxWebhooks\Jobs\DeliverWebhook;
use Luinuxscl\LnxWebhooks\Livewire\Endpoints\Index;
use Luinuxscl\LnxWebhooks\Models\WebhookDelivery;
use Luinuxscl\LnxWebhooks\Models\WebhookEndpoint;

beforeEach(function (): void {
    $this->seed(RolePermissionSeeder::class);

    app(WebhookEventRegistry::class)->register('test', [
        'contact.created' => ['label' => 'Contacto creado'],
        'company.created' => ['label' => 'Empresa creada'],
        'company.updated' => ['label' => 'Empresa actualizada'],
    ]);

    config([
        'lnx-webhooks.enabled' => true,
        'lnx-webhooks.allow_private' => true,
    ]);

    $this->admin = User::factory()->create();
    $this->admin->givePermissionTo('lnx-webhooks.manage');

    $this->actingAs($this->admin);
});

it('forbids users without lnx-webhooks.manage', function () {
    $stranger = User::factory()->create();
    $this->actingAs($stranger);

    Livewire::test(Index::class)->assertForbidden();

    $this->get(route('lnx-webhooks.endpoints'))->assertForbidden();
});

it('lists only subscribable events from the registry', function () {
    Livewire::test(Index::class)
        ->call('openCreate')
        ->assertSee('Contacto creado')
        ->assertSee('Empresa creada')
        ->assertDontSee('webhook.ping')
        ->assertDontSee(__('lnx-webhooks::webhooks.events.ping'));
});

it('shows the instance-wide warning when creating', function () {
    Livewire::test(Index::class)
        ->call('openCreate')
        ->assertSee(__('lnx-webhooks::webhooks.endpoints.instance_warning'));
});

it('rejects events that are not registered', function () {
    Livewire::test(Index::class)
        ->set('url', 'https://8.8.8.8/hook')
        ->set('selectedEvents', ['webhook.ping'])
        ->call('save')
        ->assertHasErrors('selectedEvents');

    Livewire::test(Index::class)
        ->set('url', 'https://8.8.8.8/hook')
        ->set('selectedEvents', ['contact.created', 'not.registered'])
        ->call('save')
        ->assertHasErrors('selectedEvents');

    expect(WebhookEndpoint::query()->count())->toBe(0);
});

it('rejects saving with an invalid or disallowed URL', function () {
    Livewire::test(Index::class)
        ->set('url', 'not-a-url')
        ->set('selectedEvents', ['contact.created'])
        ->call('save')
        ->assertHasErrors('url');

    Livewire::test(Index::class)
        ->set('url', 'http://hooks.example.test/hook')
        ->set('selectedEvents', ['contact.created'])
        ->call('save')
        ->assertHasErrors('url');

    config(['lnx-webhooks.allow_private' => false]);

    Livewire::test(Index::class)
        ->set('url', 'https://10.0.0.5/hook')
        ->set('selectedEvents', ['contact.created'])
        ->call('save')
        ->assertHasErrors('url');

    Livewire::test(Index::class)
        ->set('url', 'https://8.8.8.8/hook')
        ->call('save')
        ->assertHasErrors('selectedEvents');

    expect(WebhookEndpoint::query()->count())->toBe(0);
});

it('creates a webhook endpoint with public URL, optional description, and registered events', function () {
    Livewire::test(Index::class)
        ->set('url', 'https://8.8.8.8/hook')
        ->set('description', 'Sincronización CRM')
        ->set('selectedEvents', [
            'contact.created',
            'company.updated',
        ])
        ->set('isActive', false)
        ->call('save')
        ->assertHasNoErrors();

    $endpoint = WebhookEndpoint::query()->sole();

    expect($endpoint->url)->toBe('https://8.8.8.8/hook')
        ->and($endpoint->description)->toBe('Sincronización CRM')
        ->and($endpoint->events)->toBe([
            'contact.created',
            'company.updated',
        ])
        ->and($endpoint->is_active)->toBeFalse()
        ->and($endpoint->disabled_at)->toBeInstanceOf(CarbonInterface::class)
        ->and($endpoint->created_by)->toBe($this->admin->getKey())
        ->and($endpoint->secret)->toStartWith('whsec_')
        ->and($endpoint->getRawOriginal('secret'))->not->toBe($endpoint->secret);
});

it('edits an endpoint without touching its secret', function () {
    $endpoint = WebhookEndpoint::factory()->create([
        'url' => 'https://8.8.8.8/hook',
        'description' => 'Original',
        'secret' => 'whsec_secret-that-must-survive',
        'events' => ['contact.created'],
    ]);

    Livewire::test(Index::class)
        ->call('openEdit', $endpoint->getKey())
        ->set('url', 'https://8.8.8.8/updated')
        ->set('description', 'Actualizado')
        ->set('selectedEvents', ['company.created'])
        ->call('save')
        ->assertHasNoErrors();

    expect($endpoint->fresh()->url)->toBe('https://8.8.8.8/updated')
        ->and($endpoint->fresh()->description)->toBe('Actualizado')
        ->and($endpoint->fresh()->events)->toBe(['company.created'])
        ->and($endpoint->fresh()->secret)->toBe('whsec_secret-that-must-survive');
});

it('rotates the signing secret only after confirmation', function () {
    $endpoint = WebhookEndpoint::factory()->create(['secret' => 'whsec_before-rotation']);

    $component = Livewire::test(Index::class);

    $component->call('confirmRotateSecret', $endpoint->getKey());

    expect($endpoint->fresh()->secret)->toBe('whsec_before-rotation');

    $component->call('rotateSecret')->assertHasNoErrors();

    expect($endpoint->fresh()->secret)->toStartWith('whsec_')
        ->and($endpoint->fresh()->secret)->not->toBe('whsec_before-rotation');
});

it('sends a webhook.ping test delivery through DeliverWebhook', function () {
    Queue::fake();

    $endpoint = WebhookEndpoint::factory()->create([
        'events' => [],
        'is_active' => false,
    ]);

    Livewire::test(Index::class)
        ->call('ping', $endpoint->getKey())
        ->assertHasNoErrors();

    $delivery = WebhookDelivery::query()->sole();

    expect($delivery->type)->toBe('webhook.ping')
        ->and($delivery->status)->toBe(DeliveryStatus::Pending)
        ->and($delivery->payload['type'])->toBe('webhook.ping')
        ->and($delivery->payload['version'])->toBe(1)
        ->and($delivery->payload['actor'])->toBe([
            'type' => 'user',
            'id' => $this->admin->getKey(),
            'name' => $this->admin->name,
        ])
        ->and($delivery->payload['data'])->toBe([
            'endpoint_id' => $endpoint->getKey(),
            'message' => 'ping',
        ])
        ->and($delivery->payload['changes'])->toBeNull();

    Queue::assertPushed(DeliverWebhook::class, 1);
    Queue::assertPushed(
        DeliverWebhook::class,
        fn (DeliverWebhook $job): bool => $job->deliveryId === $delivery->getKey()
    );
});

it('retries only failed deliveries with the same frozen payload', function () {
    Queue::fake();

    $endpoint = WebhookEndpoint::factory()->create();

    $failed = WebhookDelivery::factory()->failed()->create([
        'endpoint_id' => $endpoint->getKey(),
        'type' => 'contact.created',
        'payload' => [
            'type' => 'contact.created',
            'data' => ['first_name' => 'Ada'],
        ],
    ]);

    $succeeded = WebhookDelivery::factory()->succeeded()->create([
        'endpoint_id' => $endpoint->getKey(),
    ]);

    $pending = WebhookDelivery::factory()->create([
        'endpoint_id' => $endpoint->getKey(),
    ]);

    Livewire::test(Index::class)
        ->call('retryDelivery', $failed->getKey())
        ->assertHasNoErrors();

    $retry = $failed->fresh();

    expect($retry->status)->toBe(DeliveryStatus::Pending)
        ->and($retry->attempts)->toBe(0)
        ->and($retry->response_code)->toBeNull()
        ->and($retry->last_error)->toBeNull()
        ->and($retry->duration_ms)->toBeNull()
        ->and($retry->payload)->toBe([
            'type' => 'contact.created',
            'data' => ['first_name' => 'Ada'],
        ]);

    Queue::assertPushed(DeliverWebhook::class, 1);

    Livewire::test(Index::class)
        ->call('retryDelivery', $succeeded->getKey())
        ->call('retryDelivery', $pending->getKey());

    Queue::assertPushed(DeliverWebhook::class, 1);

    expect($succeeded->fresh()->status)->toBe(DeliveryStatus::Succeeded)
        ->and($pending->fresh()->status)->toBe(DeliveryStatus::Pending);
});

it('reactivates a disabled endpoint clearing its failure streak', function () {
    $endpoint = WebhookEndpoint::factory()->failing()->create();

    Livewire::test(Index::class)
        ->call('toggleActive', $endpoint->getKey())
        ->assertHasNoErrors();

    $fresh = $endpoint->fresh();

    expect($fresh->is_active)->toBeTrue()
        ->and($fresh->consecutive_failures)->toBe(0)
        ->and($fresh->disabled_at)->toBeNull()
        ->and($fresh->last_error)->toBeNull();
});

it('clears the failure streak when reactivating from edit', function () {
    $endpoint = WebhookEndpoint::factory()->failing()->create([
        'url' => 'https://8.8.8.8/hook',
    ]);

    Livewire::test(Index::class)
        ->call('openEdit', $endpoint->getKey())
        ->set('isActive', true)
        ->call('save')
        ->assertHasNoErrors();

    expect($endpoint->fresh()->is_active)->toBeTrue()
        ->and($endpoint->fresh()->consecutive_failures)->toBe(0)
        ->and($endpoint->fresh()->last_error)->toBeNull();
});

it('disables an endpoint manually recording disabled_at without rewriting failure history', function () {
    $endpoint = WebhookEndpoint::factory()->create([
        'consecutive_failures' => 3,
    ]);

    Livewire::test(Index::class)
        ->call('toggleActive', $endpoint->getKey())
        ->assertHasNoErrors();

    expect($endpoint->fresh()->is_active)->toBeFalse()
        ->and($endpoint->fresh()->disabled_at)->toBeInstanceOf(CarbonInterface::class)
        ->and($endpoint->fresh()->consecutive_failures)->toBe(3);
});

it('lists endpoints with their events, description, status, last error, and secret', function () {
    WebhookEndpoint::factory()->create([
        'url' => 'https://8.8.8.8/hook',
        'description' => 'Endpoint principal',
        'secret' => 'whsec_visible-signing-secret',
        'events' => ['contact.created'],
    ]);

    Livewire::test(Index::class)
        ->assertSee('https://8.8.8.8/hook')
        ->assertSee('Endpoint principal')
        ->assertSee('whsec_visible-signing-secret')
        ->assertSee(__('lnx-webhooks::webhooks.endpoints.status.active'))
        ->assertSee(__('lnx-webhooks::webhooks.endpoints.events', [
            'count' => 1,
            'events' => 'contact.created',
        ]));

    $failing = WebhookEndpoint::factory()->failing()->create();

    Livewire::test(Index::class)
        ->assertSee(__('lnx-webhooks::webhooks.endpoints.status.inactive'))
        ->assertSee($failing->last_error);
});

it('shows the delivery log with the latest 50 deliveries of the endpoint', function () {
    $endpoint = WebhookEndpoint::factory()->create();
    $other = WebhookEndpoint::factory()->create();

    WebhookDelivery::factory()->count(55)->create(['endpoint_id' => $endpoint->getKey()]);
    WebhookDelivery::factory()->create(['endpoint_id' => $other->getKey()]);

    Livewire::test(Index::class)
        ->call('openLog', $endpoint->getKey())
        ->assertViewHas('logEndpoint', fn (WebhookEndpoint $logEndpoint): bool => $logEndpoint->is($endpoint))
        ->assertViewHas('deliveries', fn ($deliveries): bool => $deliveries->count() === 50
            && $deliveries->every(fn (WebhookDelivery $delivery): bool => $delivery->endpoint_id === $endpoint->getKey()));
});
