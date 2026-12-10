<?php

use Luinuxscl\LnxWebhooks\Events\WebhookEventRegistry;

it('registers events under a package', function () {
    $registry = new WebhookEventRegistry;

    $registry->register('crm', [
        'contact.created' => [
            'label' => 'Contacto creado',
            'description' => 'Se emite al crear un contacto.',
        ],
    ]);

    expect($registry->has('contact.created'))->toBeTrue()
        ->and($registry->has('contact.deleted'))->toBeFalse()
        ->and($registry->all()['contact.created'])->toBe([
            'package' => 'crm',
            'label' => 'Contacto creado',
            'description' => 'Se emite al crear un contacto.',
        ]);
});

it('rejects the same type from two packages', function () {
    $registry = new WebhookEventRegistry;

    $registry->register('crm', [
        'contact.created' => ['label' => 'Contacto creado'],
    ]);

    expect(fn () => $registry->register('otro', [
        'contact.created' => ['label' => 'Otro contacto'],
    ]))->toThrow(InvalidArgumentException::class);

    $registry->register('crm', [
        'contact.created' => ['label' => 'Contacto nuevo'],
    ]);

    expect($registry->all()['contact.created']['label'])->toBe('Contacto nuevo');
});

it('rejects malformed type names', function (string $invalidType) {
    $registry = new WebhookEventRegistry;

    expect(fn () => $registry->register('crm', [
        $invalidType => ['label' => 'Evento'],
    ]))->toThrow(InvalidArgumentException::class);
})->with([
    'spaces and uppercase' => 'Contact Created',
    'empty' => '',
    'single segment' => 'contact',
]);

it('rejects an empty label', function () {
    $registry = new WebhookEventRegistry;

    expect(fn () => $registry->register('crm', [
        'contact.created' => ['label' => ''],
    ]))->toThrow(InvalidArgumentException::class);
});

it('ships webhook.ping but hides it from subscription', function () {
    $registry = app(WebhookEventRegistry::class);

    expect($registry->has('webhook.ping'))->toBeTrue()
        ->and($registry->all())->toHaveKey('webhook.ping')
        ->and($registry->all()['webhook.ping']['package'])->toBe('lnx-webhooks')
        ->and(__($registry->all()['webhook.ping']['label'], [], 'es'))->toBe('Prueba de conexión')
        ->and(__($registry->all()['webhook.ping']['label'], [], 'en'))->toBe('Connection test')
        ->and($registry->subscribable())->not->toHaveKey('webhook.ping')
        ->and(app(WebhookEventRegistry::class))->toBe($registry);
});

it('lists events sorted by type', function () {
    $registry = new WebhookEventRegistry;

    $registry->register('crm', [
        'deal.won' => ['label' => 'Negocio ganado'],
        'contact.created' => ['label' => 'Contacto creado'],
    ]);
    $registry->register('billing', [
        'invoice.paid' => ['label' => 'Factura pagada'],
    ]);

    expect(array_keys($registry->all()))->toBe([
        'contact.created',
        'deal.won',
        'invoice.paid',
    ]);
});
