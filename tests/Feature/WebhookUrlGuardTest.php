<?php

use Luinuxscl\LnxWebhooks\Security\WebhookUrlGuard;
use Luinuxscl\LnxWebhooks\Security\WebhookUrlRejected;

it('guards destinations against SSRF', function () {
    config(['lnx-webhooks.allow_private' => false]);

    $guard = new WebhookUrlGuard;

    expect(fn () => $guard->ensure('http://127.0.0.1:9/hook'))->toThrow(WebhookUrlRejected::class)
        ->and(fn () => $guard->ensure('ftp://127.0.0.1/hook'))->toThrow(WebhookUrlRejected::class)
        ->and(fn () => $guard->ensure('https://10.0.0.5/hook'))->toThrow(WebhookUrlRejected::class)
        ->and(fn () => $guard->ensure('https://172.16.2.3/hook'))->toThrow(WebhookUrlRejected::class)
        ->and(fn () => $guard->ensure('https://192.168.1.5/hook'))->toThrow(WebhookUrlRejected::class)
        ->and(fn () => $guard->ensure('https://127.0.0.1/hook'))->toThrow(WebhookUrlRejected::class)
        ->and(fn () => $guard->ensure('https://169.254.9.9/hook'))->toThrow(WebhookUrlRejected::class)
        ->and(fn () => $guard->ensure('https://100.64.0.1/hook'))->toThrow(WebhookUrlRejected::class)
        ->and(fn () => $guard->ensure('https://224.0.0.1/hook'))->toThrow(WebhookUrlRejected::class)
        ->and(fn () => $guard->ensure('https://[::1]/hook'))->toThrow(WebhookUrlRejected::class)
        ->and(fn () => $guard->ensure('https://[fd00::1]/hook'))->toThrow(WebhookUrlRejected::class)
        ->and(fn () => $guard->ensure('https://[fe80::1]/hook'))->toThrow(WebhookUrlRejected::class)
        ->and(fn () => $guard->ensure('https://[::ffff:127.0.0.1]/hook'))->toThrow(WebhookUrlRejected::class)
        ->and(fn () => $guard->ensure('https://localhost/hook'))->toThrow(WebhookUrlRejected::class);

    expect(fn () => $guard->ensure('https://8.8.8.8/hook'))->not->toThrow(WebhookUrlRejected::class)
        ->and(fn () => $guard->ensure('https://[2606:4700::1111]/hook'))->not->toThrow(WebhookUrlRejected::class);

    config(['lnx-webhooks.allow_private' => true]);

    expect(fn () => $guard->ensure('https://10.0.0.5/hook'))->not->toThrow(WebhookUrlRejected::class);
});

it('pins the connection to validated addresses to prevent DNS rebinding', function () {
    config(['lnx-webhooks.allow_private' => false]);

    $guard = new class extends WebhookUrlGuard
    {
        public int $calls = 0;

        protected function resolve(string $host): array
        {
            return $this->calls++ === 0 ? ['93.184.216.34', '2606:4700::1111'] : ['10.0.0.5'];
        }
    };

    $options = $guard->ensure('https://hooks.example.com:8443/in');

    expect($options)->toBe([CURLOPT_RESOLVE => ['hooks.example.com:8443:93.184.216.34,[2606:4700::1111]']])
        ->and($guard->calls)->toBe(1)
        ->and((new WebhookUrlGuard)->ensure('https://8.8.8.8/hook'))->toBe([]);

    config(['lnx-webhooks.allow_private' => true]);

    expect((new WebhookUrlGuard)->ensure('https://hooks.example.com/in'))->toBe([]);
});
