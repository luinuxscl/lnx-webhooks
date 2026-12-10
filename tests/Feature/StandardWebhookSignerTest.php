<?php

use Luinuxscl\LnxWebhooks\Signing\InvalidWebhookSignature;
use Luinuxscl\LnxWebhooks\Signing\StandardWebhookSigner;

it('matches the Standard Webhooks test vector', function () {
    $secret = 'whsec_MfKQ9r8GKYqrTwjUPD8ILPZIo2LaLaSw';
    $id = 'msg_p5jXN8AQM9LWM0D4loKWxJek';
    $ts = 1614265330;
    $body = '{"test": 2432232314}';

    expect(app(StandardWebhookSigner::class)->sign($secret, $id, $ts, $body))
        ->toBe('v1,g0hM9SsE+OTPJTGt/tmIKtSyZlE3uFJELVlNIOLJ1OE=');
});

it('verifies its own signature', function () {
    $signer = app(StandardWebhookSigner::class);
    $secret = $signer->generateSecret();
    $id = 'msg_self_123';
    $ts = 1700000000;
    $body = '{"event":"user.created","id":42}';

    $signature = $signer->sign($secret, $id, $ts, $body);

    $signer->verify($secret, $body, $id, (string) $ts, $signature, $ts);

    expect(true)->toBeTrue();
});

it('rejects a tampered body', function () {
    $signer = app(StandardWebhookSigner::class);
    $secret = $signer->generateSecret();
    $id = 'msg_tamper_1';
    $ts = 1700000000;
    $body = '{"amount":100}';
    $signature = $signer->sign($secret, $id, $ts, $body);

    expect(fn () => $signer->verify($secret, '{"amount":999}', $id, (string) $ts, $signature, $ts))
        ->toThrow(fn (InvalidWebhookSignature $e) => $e->reason === 'signature_mismatch');
});

it('rejects missing headers', function (?string $id, ?string $timestamp, ?string $signature) {
    $signer = app(StandardWebhookSigner::class);
    $secret = $signer->generateSecret();

    expect(fn () => $signer->verify($secret, '{}', $id, $timestamp, $signature, 1700000000))
        ->toThrow(fn (InvalidWebhookSignature $e) => $e->reason === 'missing_headers');
})->with([
    'null id' => [null, '1700000000', 'v1,abc'],
    'empty id' => ['', '1700000000', 'v1,abc'],
    'null timestamp' => ['msg_1', null, 'v1,abc'],
    'empty timestamp' => ['msg_1', '', 'v1,abc'],
    'null signature' => ['msg_1', '1700000000', null],
    'empty signature' => ['msg_1', '1700000000', ''],
]);

it('accepts any of several signatures', function () {
    $signer = app(StandardWebhookSigner::class);
    $secret = $signer->generateSecret();
    $id = 'msg_multi_1';
    $ts = 1700000000;
    $body = '{"ok":true}';

    $validSignature = $signer->sign($secret, $id, $ts, $body);
    $header = "v2,ignored v1,AAAA {$validSignature}";

    $signer->verify($secret, $body, $id, (string) $ts, $header, $ts);

    expect(true)->toBeTrue();
});

it('accepts 300 seconds of skew and rejects 301 in both directions', function () {
    $signer = app(StandardWebhookSigner::class);
    $secret = $signer->generateSecret();
    $id = 'msg_skew_1';
    $ts = 1700000000;
    $body = '{"skew":true}';
    $signature = $signer->sign($secret, $id, $ts, $body);

    $signer->verify($secret, $body, $id, (string) $ts, $signature, $ts + 300);
    $signer->verify($secret, $body, $id, (string) $ts, $signature, $ts - 300);

    expect(fn () => $signer->verify($secret, $body, $id, (string) $ts, $signature, $ts + 301))
        ->toThrow(fn (InvalidWebhookSignature $e) => $e->reason === 'timestamp_out_of_tolerance')
        ->and(fn () => $signer->verify($secret, $body, $id, (string) $ts, $signature, $ts - 301))
        ->toThrow(fn (InvalidWebhookSignature $e) => $e->reason === 'timestamp_out_of_tolerance')
        ->and(fn () => $signer->verify($secret, $body, $id, 'not-a-number', $signature, $ts))
        ->toThrow(fn (InvalidWebhookSignature $e) => $e->reason === 'timestamp_out_of_tolerance');
});

it('rejects an invalid secret', function (string $badSecret) {
    $signer = app(StandardWebhookSigner::class);
    $ts = 1700000000;

    expect(fn () => $signer->sign($badSecret, 'msg_1', $ts, '{}'))
        ->toThrow(fn (InvalidWebhookSignature $e) => $e->reason === 'invalid_secret')
        ->and(fn () => $signer->verify($badSecret, '{}', 'msg_1', (string) $ts, 'v1,AAAA', $ts))
        ->toThrow(fn (InvalidWebhookSignature $e) => $e->reason === 'invalid_secret');
})->with([
    'missing prefix' => ['MfKQ9r8GKYqrTwjUPD8ILPZIo2LaLaSw'],
    'empty payload' => ['whsec_'],
    'invalid base64' => ['whsec_%%%not-base64%%%'],
]);

it('generates whsec secrets of 32 bytes', function () {
    $signer = app(StandardWebhookSigner::class);
    $secret = $signer->generateSecret();

    expect($secret)->toStartWith('whsec_');

    $decoded = base64_decode(substr($secret, 6), true);

    expect($decoded)->not->toBeFalse()
        ->and(strlen((string) $decoded))->toBe(32);
});

it('builds the three standard headers', function () {
    $signer = app(StandardWebhookSigner::class);
    $secret = 'whsec_MfKQ9r8GKYqrTwjUPD8ILPZIo2LaLaSw';
    $id = 'msg_p5jXN8AQM9LWM0D4loKWxJek';
    $ts = 1614265330;
    $body = '{"test": 2432232314}';

    $headers = $signer->headers($secret, $id, $ts, $body);

    expect($headers)->toBe([
        'webhook-id' => $id,
        'webhook-timestamp' => (string) $ts,
        'webhook-signature' => 'v1,g0hM9SsE+OTPJTGt/tmIKtSyZlE3uFJELVlNIOLJ1OE=',
    ]);
});
