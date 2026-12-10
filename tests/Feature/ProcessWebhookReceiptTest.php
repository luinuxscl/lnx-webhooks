<?php

use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Luinuxscl\LnxWebhooks\Enums\ReceiptStatus;
use Luinuxscl\LnxWebhooks\Handlers\ReceivedWebhook;
use Luinuxscl\LnxWebhooks\Handlers\WebhookHandler;
use Luinuxscl\LnxWebhooks\Handlers\WebhookHandlerRegistry;
use Luinuxscl\LnxWebhooks\Jobs\ProcessWebhookReceipt;
use Luinuxscl\LnxWebhooks\Models\WebhookReceipt;
use Luinuxscl\LnxWebhooks\Models\WebhookSource;

class RecordingTestWebhookHandler implements WebhookHandler
{
    /** @var list<ReceivedWebhook> */
    public static array $received = [];

    public function handle(ReceivedWebhook $webhook): void
    {
        self::$received[] = $webhook;
    }
}

class FailingTestWebhookHandler implements WebhookHandler
{
    public static string $errorMessage = 'Downstream service unavailable';

    public function handle(ReceivedWebhook $webhook): void
    {
        throw new RuntimeException(self::$errorMessage);
    }
}

beforeEach(function (): void {
    RecordingTestWebhookHandler::$received = [];
    FailingTestWebhookHandler::$errorMessage = 'Downstream service unavailable';
});

it('validates handler registrations in the registry', function () {
    $registry = new WebhookHandlerRegistry;

    $registry->on('crm', 'customer.created', RecordingTestWebhookHandler::class);

    expect($registry->for('customer.created'))->toBe(RecordingTestWebhookHandler::class)
        ->and($registry->for('customer.deleted'))->toBeNull();

    // Same package can update its own handler
    $registry->on('crm', 'customer.created', FailingTestWebhookHandler::class);
    expect($registry->for('customer.created'))->toBe(FailingTestWebhookHandler::class);

    // Different package cannot claim the same event type
    expect(fn () => $registry->on('billing', 'customer.created', RecordingTestWebhookHandler::class))
        ->toThrow(InvalidArgumentException::class);

    // Invalid event type format
    expect(fn () => $registry->on('crm', 'invalid', RecordingTestWebhookHandler::class))
        ->toThrow(InvalidArgumentException::class);

    // Class that does not implement WebhookHandler
    expect(fn () => $registry->on('crm', 'order.created', stdClass::class))
        ->toThrow(InvalidArgumentException::class);
});

it('processes a receipt through its registered handler', function () {
    app(WebhookHandlerRegistry::class)->on('test-pkg', 'customer.created', RecordingTestWebhookHandler::class);

    $source = WebhookSource::factory()->create(['slug' => 'billing']);
    $timestamp = '2026-12-10T12:30:00+00:00';

    $receipt = WebhookReceipt::factory()->create([
        'source_id' => $source->id,
        'message_id' => 'msg_handler_1',
        'type' => 'customer.created',
        'payload' => [
            'type' => 'customer.created',
            'timestamp' => $timestamp,
            'version' => 1,
            'actor' => ['type' => 'user', 'id' => 5, 'name' => 'Luis'],
            'data' => ['id' => 99, 'name' => 'Acme'],
            'changes' => ['name' => 'Acme'],
        ],
    ]);

    (new ProcessWebhookReceipt($receipt->id))->handle();

    $fresh = $receipt->fresh();

    expect($fresh->status)->toBe(ReceiptStatus::Processed)
        ->and($fresh->attempts)->toBe(1)
        ->and($fresh->last_error)->toBeNull()
        ->and($fresh->processed_at)->not->toBeNull()
        ->and(RecordingTestWebhookHandler::$received)->toHaveCount(1);

    $received = RecordingTestWebhookHandler::$received[0];

    expect($received->source)->toBe('billing')
        ->and($received->messageId)->toBe('msg_handler_1')
        ->and($received->type)->toBe('customer.created')
        ->and($received->timestamp)->toBeInstanceOf(CarbonImmutable::class)
        ->and($received->timestamp->toIso8601String())->toBe(CarbonImmutable::parse($timestamp)->toIso8601String())
        ->and($received->actor)->toBe(['type' => 'user', 'id' => 5, 'name' => 'Luis'])
        ->and($received->data)->toBe(['id' => 99, 'name' => 'Acme'])
        ->and($received->changes)->toBe(['name' => 'Acme']);
});

it('falls back to receipt created_at when payload timestamp is missing', function () {
    app(WebhookHandlerRegistry::class)->on('test-pkg', 'customer.updated', RecordingTestWebhookHandler::class);

    $source = WebhookSource::factory()->create(['slug' => 'crm']);
    $receipt = WebhookReceipt::factory()->create([
        'source_id' => $source->id,
        'type' => 'customer.updated',
        'payload' => [
            'type' => 'customer.updated',
            'data' => ['id' => 10],
        ],
    ]);

    (new ProcessWebhookReceipt($receipt->id))->handle();

    expect(RecordingTestWebhookHandler::$received)->toHaveCount(1)
        ->and(RecordingTestWebhookHandler::$received[0]->timestamp->timestamp)->toBe($receipt->created_at->timestamp);
});

it('marks receipts without a registered handler as unhandled', function () {
    $source = WebhookSource::factory()->create(['slug' => 'external']);
    $receipt = WebhookReceipt::factory()->create([
        'source_id' => $source->id,
        'type' => 'unknown.event_type',
    ]);

    (new ProcessWebhookReceipt($receipt->id))->handle();

    $fresh = $receipt->fresh();

    expect($fresh->status)->toBe(ReceiptStatus::Unhandled)
        ->and($fresh->attempts)->toBe(1)
        ->and($fresh->processed_at)->toBeNull();
});

it('retries failing handlers and marks failed with truncated error on the final attempt', function () {
    app(WebhookHandlerRegistry::class)->on('test-pkg', 'invoice.failed', FailingTestWebhookHandler::class);

    $longMessage = str_repeat('X', 1500);
    FailingTestWebhookHandler::$errorMessage = $longMessage;

    $source = WebhookSource::factory()->create(['slug' => 'billing']);
    $receipt = WebhookReceipt::factory()->create([
        'source_id' => $source->id,
        'type' => 'invoice.failed',
    ]);

    // Attempt 1: throws and stays received
    expect(fn () => (new ProcessWebhookReceipt($receipt->id))->handle())
        ->toThrow(RuntimeException::class);

    expect($receipt->fresh()->status)->toBe(ReceiptStatus::Received)
        ->and($receipt->fresh()->attempts)->toBe(1)
        ->and($receipt->fresh()->last_error)->toBe(Str::limit($longMessage, 1000, ''));

    // Attempt 2: throws and stays received
    expect(fn () => (new ProcessWebhookReceipt($receipt->id))->handle())
        ->toThrow(RuntimeException::class);

    expect($receipt->fresh()->status)->toBe(ReceiptStatus::Received)
        ->and($receipt->fresh()->attempts)->toBe(2);

    // Attempt 3 (final): marks failed and does not rethrow
    (new ProcessWebhookReceipt($receipt->id))->handle();

    $fresh = $receipt->fresh();

    expect($fresh->status)->toBe(ReceiptStatus::Failed)
        ->and($fresh->attempts)->toBe(3)
        ->and($fresh->last_error)->toHaveLength(1000);
});

it('ignores receipts that are no longer in received status', function () {
    app(WebhookHandlerRegistry::class)->on('test-pkg', 'customer.created', RecordingTestWebhookHandler::class);

    $receipt = WebhookReceipt::factory()->processed()->create([
        'type' => 'customer.created',
    ]);

    (new ProcessWebhookReceipt($receipt->id))->handle();

    expect(RecordingTestWebhookHandler::$received)->toBeEmpty()
        ->and($receipt->fresh()->attempts)->toBe(1);
});
