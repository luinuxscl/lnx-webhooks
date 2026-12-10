<?php

use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\URL;
use Luinuxscl\LnxWebhooks\Enums\DeliveryStatus;
use Luinuxscl\LnxWebhooks\Enums\ReceiptStatus;
use Luinuxscl\LnxWebhooks\Events\WebhookEventRegistry;
use Luinuxscl\LnxWebhooks\Handlers\ReceivedWebhook;
use Luinuxscl\LnxWebhooks\Handlers\WebhookHandler;
use Luinuxscl\LnxWebhooks\Handlers\WebhookHandlerRegistry;
use Luinuxscl\LnxWebhooks\Models\WebhookDelivery;
use Luinuxscl\LnxWebhooks\Models\WebhookEndpoint;
use Luinuxscl\LnxWebhooks\Models\WebhookReceipt;
use Luinuxscl\LnxWebhooks\Models\WebhookSource;
use Luinuxscl\LnxWebhooks\Signing\StandardWebhookSigner;
use Luinuxscl\LnxWebhooks\Support\WebhookActor;
use Luinuxscl\LnxWebhooks\Webhooks;

class EndToEndTestWebhookHandler implements WebhookHandler
{
    /** @var list<ReceivedWebhook> */
    public static array $received = [];

    public function handle(ReceivedWebhook $webhook): void
    {
        self::$received[] = $webhook;
    }
}

beforeEach(function (): void {
    EndToEndTestWebhookHandler::$received = [];
});

it('delivers from an endpoint to a source in the same app and runs the handler', function () {
    config([
        'lnx-webhooks.enabled' => true,
        'lnx-webhooks.allow_private' => true,
        'queue.default' => 'sync',
    ]);

    URL::forceScheme('https');

    app(WebhookEventRegistry::class)->register('test', [
        'contact.created' => ['label' => 'Contacto creado'],
    ]);

    app(WebhookHandlerRegistry::class)->on(
        'test',
        'contact.created',
        EndToEndTestWebhookHandler::class,
    );

    $secret = app(StandardWebhookSigner::class)->generateSecret();

    WebhookSource::factory()->create([
        'slug' => 'self',
        'name' => 'Self Loopback',
        'secret' => $secret,
        'events' => ['contact.created'],
        'is_active' => true,
    ]);

    WebhookEndpoint::factory()->create([
        'url' => route('lnx-webhooks.receive', 'self'),
        'secret' => $secret,
        'events' => ['contact.created'],
        'is_active' => true,
    ]);

    Http::fake([
        '*' => function (HttpClientRequest $request) {
            $path = parse_url($request->url(), PHP_URL_PATH) ?: '/';
            $server = [];

            foreach ($request->headers() as $name => $values) {
                $key = strtoupper(str_replace('-', '_', $name));
                $value = implode(', ', $values);

                if ($key === 'CONTENT_TYPE') {
                    $server['CONTENT_TYPE'] = $value;
                } else {
                    $server['HTTP_'.$key] = $value;
                }
            }

            $response = $this->call('POST', $path, [], [], [], $server, $request->body());

            return Http::response((string) $response->getContent(), $response->getStatusCode());
        },
    ]);

    app(Webhooks::class)->dispatch(
        'contact.created',
        ['id' => 5, 'name' => 'Ana'],
        WebhookActor::user(1, 'Luis'),
    );

    $delivery = WebhookDelivery::query()->sole();
    $receipt = WebhookReceipt::query()->sole();

    expect($delivery->status)->toBe(DeliveryStatus::Succeeded)
        ->and($receipt->status)->toBe(ReceiptStatus::Processed)
        ->and(EndToEndTestWebhookHandler::$received)->toHaveCount(1);

    $handled = EndToEndTestWebhookHandler::$received[0];

    expect($handled->type)->toBe('contact.created')
        ->and($handled->data)->toBe(['id' => 5, 'name' => 'Ana'])
        ->and($handled->actor['type'] ?? null)->toBe('user')
        ->and($handled->source)->toBe('self');
});
