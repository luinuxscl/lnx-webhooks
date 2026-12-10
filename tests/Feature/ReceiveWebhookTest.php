<?php

use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Luinuxscl\LnxWebhooks\Enums\ReceiptStatus;
use Luinuxscl\LnxWebhooks\Jobs\ProcessWebhookReceipt;
use Luinuxscl\LnxWebhooks\Models\WebhookReceipt;
use Luinuxscl\LnxWebhooks\Models\WebhookSource;
use Luinuxscl\LnxWebhooks\Signing\StandardWebhookSigner;

function postSignedWebhook(
    string $slug,
    string $secret,
    string $body,
    ?string $id = 'msg_123',
    ?int $timestamp = null,
): TestResponse {
    $signer = app(StandardWebhookSigner::class);
    $ts = $timestamp ?? time();

    $headers = [
        'Content-Type' => 'application/json',
    ];

    if ($id !== null) {
        $headers = array_merge($headers, $signer->headers($secret, $id, $ts, $body));
    }

    return test()->call(
        'POST',
        route('lnx-webhooks.receive', ['source' => $slug]),
        [],
        [],
        [],
        transformHeadersToServerVars($headers),
        $body,
    );
}

function transformHeadersToServerVars(array $headers): array
{
    $server = [];

    foreach ($headers as $key => $value) {
        $normalized = strtoupper(str_replace('-', '_', $key));
        if ($normalized === 'CONTENT_TYPE') {
            $server['CONTENT_TYPE'] = $value;
        } else {
            $server['HTTP_'.$normalized] = $value;
        }
    }

    return $server;
}

it('accepts a valid signed webhook and queues processing', function () {
    Queue::fake();

    $source = WebhookSource::factory()->create([
        'slug' => 'billing-app',
        'events' => ['customer.created'],
        'last_received_at' => null,
    ]);

    $body = json_encode([
        'type' => 'customer.created',
        'timestamp' => now()->toIso8601String(),
        'version' => 1,
        'actor' => ['type' => 'user', 'id' => 7, 'name' => 'Ana'],
        'data' => ['id' => 42],
        'changes' => null,
    ], JSON_THROW_ON_ERROR);

    $response = postSignedWebhook($source->slug, $source->secret, $body, 'msg_valid_1');

    $response->assertStatus(200)
        ->assertContent('');

    $receipt = WebhookReceipt::query()->first();

    expect($receipt)->not->toBeNull()
        ->and($receipt->source_id)->toBe($source->id)
        ->and($receipt->message_id)->toBe('msg_valid_1')
        ->and($receipt->type)->toBe('customer.created')
        ->and($receipt->status)->toBe(ReceiptStatus::Received)
        ->and($receipt->attempts)->toBe(0)
        ->and($source->fresh()->last_received_at)->not->toBeNull();

    Queue::assertPushed(ProcessWebhookReceipt::class, fn (ProcessWebhookReceipt $job): bool => $job->receiptId === $receipt->id);
});

it('returns 404 for unknown or inactive sources', function () {
    Queue::fake();

    $inactive = WebhookSource::factory()->inactive()->create([
        'slug' => 'disabled-source',
        'events' => ['customer.created'],
    ]);

    $body = json_encode(['type' => 'customer.created', 'data' => []], JSON_THROW_ON_ERROR);

    postSignedWebhook('does-not-exist', app(StandardWebhookSigner::class)->generateSecret(), $body, 'msg_404_1')
        ->assertStatus(404);

    postSignedWebhook($inactive->slug, $inactive->secret, $body, 'msg_404_2')
        ->assertStatus(404);

    expect(WebhookReceipt::query()->count())->toBe(0);
    Queue::assertNothingPushed();
});

it('returns 401 for a bad signature or stale timestamp', function () {
    Queue::fake();

    $source = WebhookSource::factory()->create([
        'slug' => 'crm-app',
        'events' => ['customer.created'],
    ]);

    $body = json_encode(['type' => 'customer.created', 'data' => []], JSON_THROW_ON_ERROR);

    // Wrong secret -> bad signature
    $wrongSecret = app(StandardWebhookSigner::class)->generateSecret();
    $badSigResponse = postSignedWebhook($source->slug, $wrongSecret, $body, 'msg_bad_sig');
    $badSigResponse->assertStatus(401)->assertContent('');

    // Stale timestamp (beyond 300s tolerance)
    $staleResponse = postSignedWebhook($source->slug, $source->secret, $body, 'msg_stale', time() - 301);
    $staleResponse->assertStatus(401)->assertContent('');

    // Missing signature headers
    $this->postJson(route('lnx-webhooks.receive', ['source' => $source->slug]), ['type' => 'customer.created'])
        ->assertStatus(401)
        ->assertContent('');

    expect(WebhookReceipt::query()->count())->toBe(0);
    Queue::assertNothingPushed();
});

it('returns 400 for invalid json or missing string type', function () {
    Queue::fake();

    $source = WebhookSource::factory()->create([
        'slug' => 'json-source',
        'events' => ['customer.created'],
    ]);

    postSignedWebhook($source->slug, $source->secret, '{invalid json', 'msg_bad_json')
        ->assertStatus(400)
        ->assertContent('');

    postSignedWebhook($source->slug, $source->secret, '{"data":{"id":1}}', 'msg_no_type')
        ->assertStatus(400)
        ->assertContent('');

    postSignedWebhook($source->slug, $source->secret, '{"type":123}', 'msg_int_type')
        ->assertStatus(400)
        ->assertContent('');

    expect(WebhookReceipt::query()->count())->toBe(0);
    Queue::assertNothingPushed();
});

it('returns 422 for a type the source does not accept', function () {
    Queue::fake();

    $source = WebhookSource::factory()->create([
        'slug' => 'limited-source',
        'events' => ['customer.created'],
    ]);

    $body = json_encode(['type' => 'invoice.paid', 'data' => ['id' => 9]], JSON_THROW_ON_ERROR);

    postSignedWebhook($source->slug, $source->secret, $body, 'msg_unaccepted')
        ->assertStatus(422)
        ->assertContent('');

    expect(WebhookReceipt::query()->count())->toBe(0);
    Queue::assertNothingPushed();
});

it('verifies against the raw body', function () {
    Queue::fake();

    $source = WebhookSource::factory()->create([
        'slug' => 'n8n-source',
        'events' => ['customer.created'],
    ]);

    $rawBody = '{"type":"customer.created", "data":{"name":"Peñalolén \/ Ñuñoa"}}';

    postSignedWebhook($source->slug, $source->secret, $rawBody, 'msg_raw_1')
        ->assertStatus(200)
        ->assertContent('');

    expect(WebhookReceipt::query()->where('message_id', 'msg_raw_1')->exists())->toBeTrue();
    Queue::assertPushed(ProcessWebhookReceipt::class, 1);
});

it('acknowledges a repeated webhook-id without processing it twice', function () {
    Queue::fake();

    $source = WebhookSource::factory()->create([
        'slug' => 'dedup-source',
        'events' => ['customer.created'],
    ]);

    $body = json_encode(['type' => 'customer.created', 'data' => ['id' => 1]], JSON_THROW_ON_ERROR);

    postSignedWebhook($source->slug, $source->secret, $body, 'msg_dup_1')->assertStatus(200);
    postSignedWebhook($source->slug, $source->secret, $body, 'msg_dup_1')->assertStatus(200);

    expect(WebhookReceipt::query()->where('source_id', $source->id)->where('message_id', 'msg_dup_1')->count())->toBe(1);
    Queue::assertPushed(ProcessWebhookReceipt::class, 1);

    // Simulate concurrent race condition: row is inserted right before the second request's insert.
    $raceInserting = true;
    WebhookReceipt::creating(function (WebhookReceipt $receipt) use (&$raceInserting): void {
        if (! $raceInserting) {
            return;
        }

        $raceInserting = false;

        WebhookReceipt::query()->insert([
            'source_id' => $receipt->source_id,
            'message_id' => $receipt->message_id,
            'type' => $receipt->type,
            'payload' => json_encode($receipt->payload),
            'status' => ReceiptStatus::Received->value,
            'attempts' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    });

    postSignedWebhook($source->slug, $source->secret, $body, 'msg_race_1')
        ->assertStatus(200)
        ->assertContent('');

    expect(WebhookReceipt::query()->where('source_id', $source->id)->where('message_id', 'msg_race_1')->count())->toBe(1);
    Queue::assertPushed(ProcessWebhookReceipt::class, 1);
});

it('registers the inbound route without web or csrf middleware', function () {
    $route = Route::getRoutes()->getByName('lnx-webhooks.receive');

    expect($route)->not->toBeNull()
        ->and($route->uri())->toBe('webhooks/in/{source}')
        ->and($route->gatherMiddleware())->toContain('throttle:60,1')
        ->and($route->gatherMiddleware())->not->toContain('web');
});
