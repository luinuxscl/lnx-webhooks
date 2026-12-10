<?php

use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Luinuxscl\LnxWebhooks\Enums\ReceiptStatus;
use Luinuxscl\LnxWebhooks\Events\WebhookEventRegistry;
use Luinuxscl\LnxWebhooks\Jobs\ProcessWebhookReceipt;
use Luinuxscl\LnxWebhooks\Livewire\Endpoints\Index as EndpointsIndex;
use Luinuxscl\LnxWebhooks\Livewire\Sources\Index as SourcesIndex;
use Luinuxscl\LnxWebhooks\Models\WebhookReceipt;
use Luinuxscl\LnxWebhooks\Models\WebhookSource;

beforeEach(function (): void {
    $this->seed(RolePermissionSeeder::class);

    app(WebhookEventRegistry::class)->register('test', [
        'contact.created' => ['label' => 'Contacto creado'],
    ]);

    $this->admin = User::factory()->create();
    $this->admin->givePermissionTo('lnx-webhooks.manage');

    $this->actingAs($this->admin);
});

it('forbids users without lnx-webhooks.manage', function () {
    $stranger = User::factory()->create();
    $this->actingAs($stranger);

    Livewire::test(SourcesIndex::class)->assertForbidden();

    $this->get(route('lnx-webhooks.sources'))->assertForbidden();
});

it('links outbound and inbound screens through tabs', function () {
    Livewire::test(EndpointsIndex::class)
        ->assertSee(__('lnx-webhooks::webhooks.tabs.outbound'))
        ->assertSee(__('lnx-webhooks::webhooks.tabs.inbound'))
        ->assertSee(route('lnx-webhooks.endpoints'))
        ->assertSee(route('lnx-webhooks.sources'));

    Livewire::test(SourcesIndex::class)
        ->assertSee(__('lnx-webhooks::webhooks.tabs.outbound'))
        ->assertSee(__('lnx-webhooks::webhooks.tabs.inbound'))
        ->assertSee(route('lnx-webhooks.endpoints'))
        ->assertSee(route('lnx-webhooks.sources'));
});

it('creates a source with a generated secret and suggested slug', function () {
    Livewire::test(SourcesIndex::class)
        ->set('name', 'Stripe Billing')
        ->set('eventsInput', "invoice.paid\ncustomer.updated, invoice.paid")
        ->set('isActive', true)
        ->call('save')
        ->assertHasNoErrors();

    $source = WebhookSource::query()->sole();

    expect($source->name)->toBe('Stripe Billing')
        ->and($source->slug)->toBe('stripe-billing')
        ->and($source->events)->toBe(['invoice.paid', 'customer.updated'])
        ->and($source->is_active)->toBeTrue()
        ->and($source->secret)->toStartWith('whsec_')
        ->and($source->getRawOriginal('secret'))->not->toBe($source->secret);
});

it('creates a source with a pasted secret', function () {
    $pasted = 'whsec_MfKQ9r8GKYqrTwjUPD8ILPZIo2LaLaSw';

    Livewire::test(SourcesIndex::class)
        ->set('name', 'n8n')
        ->set('slug', 'n8n-prod')
        ->set('eventsInput', 'contact.created')
        ->set('secretInput', $pasted)
        ->call('save')
        ->assertHasNoErrors();

    $source = WebhookSource::query()->sole();

    expect($source->slug)->toBe('n8n-prod')
        ->and($source->secret)->toBe($pasted);
});

it('rejects a malformed secret when creating', function () {
    Livewire::test(SourcesIndex::class)
        ->set('name', 'Bad Secret')
        ->set('slug', 'bad-secret')
        ->set('eventsInput', 'contact.created')
        ->set('secretInput', 'not-a-whsec-secret')
        ->call('save')
        ->assertHasErrors('secretInput');

    Livewire::test(SourcesIndex::class)
        ->set('name', 'Bad Secret 2')
        ->set('slug', 'bad-secret-2')
        ->set('eventsInput', 'contact.created')
        ->set('secretInput', 'whsec_invalid!chars')
        ->call('save')
        ->assertHasErrors('secretInput');

    expect(WebhookSource::query()->count())->toBe(0);
});

it('rejects malformed event types', function () {
    Livewire::test(SourcesIndex::class)
        ->set('name', 'Bad Events')
        ->set('slug', 'bad-events')
        ->set('eventsInput', 'singleword')
        ->call('save')
        ->assertHasErrors('eventsInput');

    Livewire::test(SourcesIndex::class)
        ->set('name', 'Bad Events 2')
        ->set('slug', 'bad-events-2')
        ->set('eventsInput', 'Contact.Created')
        ->call('save')
        ->assertHasErrors('eventsInput');

    Livewire::test(SourcesIndex::class)
        ->set('name', 'Empty Events')
        ->set('slug', 'empty-events')
        ->set('eventsInput', " , \n ")
        ->call('save')
        ->assertHasErrors('eventsInput');

    expect(WebhookSource::query()->count())->toBe(0);
});

it('enforces unique slugs across sources', function () {
    WebhookSource::factory()->create(['slug' => 'stripe']);

    Livewire::test(SourcesIndex::class)
        ->set('name', 'Stripe Duplicate')
        ->set('slug', 'stripe')
        ->set('eventsInput', 'invoice.paid')
        ->call('save')
        ->assertHasErrors('slug');

    expect(WebhookSource::query()->count())->toBe(1);
});

it('edits a source without modifying its secret', function () {
    $source = WebhookSource::factory()->create([
        'name' => 'Original',
        'slug' => 'original-slug',
        'secret' => 'whsec_keepThisSecret123456',
        'events' => ['contact.created'],
    ]);

    Livewire::test(SourcesIndex::class)
        ->call('openEdit', $source->getKey())
        ->set('name', 'Updated Name')
        ->set('slug', 'updated-slug')
        ->set('eventsInput', 'company.created, company.updated')
        ->call('save')
        ->assertHasNoErrors();

    $fresh = $source->fresh();

    expect($fresh->name)->toBe('Updated Name')
        ->and($fresh->slug)->toBe('updated-slug')
        ->and($fresh->events)->toBe(['company.created', 'company.updated'])
        ->and($fresh->secret)->toBe('whsec_keepThisSecret123456');
});

it('toggles source active state', function () {
    $source = WebhookSource::factory()->create(['is_active' => true]);

    Livewire::test(SourcesIndex::class)
        ->call('toggleActive', $source->getKey());

    expect($source->fresh()->is_active)->toBeFalse();

    Livewire::test(SourcesIndex::class)
        ->call('toggleActive', $source->getKey());

    expect($source->fresh()->is_active)->toBeTrue();
});

it('rotates the verification secret with a generated or pasted value', function () {
    $source = WebhookSource::factory()->create([
        'secret' => 'whsec_beforeRotationValue',
    ]);

    $component = Livewire::test(SourcesIndex::class);

    $component->call('confirmRotateSecret', $source->getKey());
    expect($source->fresh()->secret)->toBe('whsec_beforeRotationValue');

    // Rejects malformed pasted secret
    $component
        ->set('rotateSecretInput', 'invalid-secret')
        ->call('rotateSecret')
        ->assertHasErrors('rotateSecretInput');

    expect($source->fresh()->secret)->toBe('whsec_beforeRotationValue');

    // Rotates with pasted valid secret
    $pasted = 'whsec_MfKQ9r8GKYqrTwjUPD8ILPZIo2LaLaSw';
    $component
        ->set('rotateSecretInput', $pasted)
        ->call('rotateSecret')
        ->assertHasNoErrors();

    expect($source->fresh()->secret)->toBe($pasted);

    // Rotates with generated secret when input is blank
    $component
        ->call('confirmRotateSecret', $source->getKey())
        ->call('rotateSecret')
        ->assertHasNoErrors();

    expect($source->fresh()->secret)->toStartWith('whsec_')
        ->and($source->fresh()->secret)->not->toBe($pasted);
});

it('displays the full receive URL for each source', function () {
    $source = WebhookSource::factory()->create(['slug' => 'billing-events']);

    Livewire::test(SourcesIndex::class)
        ->assertSee(route('lnx-webhooks.receive', $source->slug));
});

it('shows receipt history and retries failed or unhandled receipts', function () {
    Queue::fake();

    $source = WebhookSource::factory()->create(['slug' => 'crm-in']);

    $failed = WebhookReceipt::factory()->failed()->create([
        'source_id' => $source->getKey(),
        'message_id' => 'msg_failed_1',
        'type' => 'contact.created',
        'last_error' => 'Timeout error',
    ]);

    $unhandled = WebhookReceipt::factory()->unhandled()->create([
        'source_id' => $source->getKey(),
        'message_id' => 'msg_unhandled_1',
        'type' => 'unknown.event',
    ]);

    $processed = WebhookReceipt::factory()->processed()->create([
        'source_id' => $source->getKey(),
        'message_id' => 'msg_processed_1',
    ]);

    $received = WebhookReceipt::factory()->create([
        'source_id' => $source->getKey(),
        'message_id' => 'msg_received_1',
    ]);

    Livewire::test(SourcesIndex::class)
        ->call('openLog', $source->getKey())
        ->assertSee('msg_failed_1')
        ->assertSee('Timeout error')
        ->assertSee('msg_unhandled_1')
        ->call('retryReceipt', $failed->getKey())
        ->call('retryReceipt', $unhandled->getKey())
        ->call('retryReceipt', $processed->getKey())
        ->call('retryReceipt', $received->getKey())
        ->assertHasNoErrors();

    expect($failed->fresh()->status)->toBe(ReceiptStatus::Received)
        ->and($failed->fresh()->attempts)->toBe(0)
        ->and($failed->fresh()->last_error)->toBeNull()
        ->and($unhandled->fresh()->status)->toBe(ReceiptStatus::Received)
        ->and($unhandled->fresh()->attempts)->toBe(0)
        ->and($processed->fresh()->status)->toBe(ReceiptStatus::Processed);

    Queue::assertPushed(ProcessWebhookReceipt::class, 2);
    Queue::assertPushed(
        ProcessWebhookReceipt::class,
        fn (ProcessWebhookReceipt $job): bool => $job->receiptId === $failed->getKey()
    );
    Queue::assertPushed(
        ProcessWebhookReceipt::class,
        fn (ProcessWebhookReceipt $job): bool => $job->receiptId === $unhandled->getKey()
    );
});
