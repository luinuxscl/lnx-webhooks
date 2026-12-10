<?php

namespace Luinuxscl\LnxWebhooks\Signing;

/**
 * Firma y verifica payloads según la especificación Standard Webhooks v1 (HMAC-SHA256).
 */
final class StandardWebhookSigner
{
    private const SECRET_PREFIX = 'whsec_';

    private const SIGNATURE_VERSION_PREFIX = 'v1,';

    private const DEFAULT_TOLERANCE_SECONDS = 300;

    public function generateSecret(): string
    {
        return self::SECRET_PREFIX.base64_encode(random_bytes(32));
    }

    public function sign(string $secret, string $id, int $timestamp, string $body): string
    {
        $key = $this->decodeSecret($secret);

        return self::SIGNATURE_VERSION_PREFIX.$this->computeDigest($key, $id, $timestamp, $body);
    }

    /**
     * @return array{'webhook-id': string, 'webhook-timestamp': string, 'webhook-signature': string}
     */
    public function headers(string $secret, string $id, int $timestamp, string $body): array
    {
        return [
            'webhook-id' => $id,
            'webhook-timestamp' => (string) $timestamp,
            'webhook-signature' => $this->sign($secret, $id, $timestamp, $body),
        ];
    }

    public function verify(
        string $secret,
        string $body,
        ?string $id,
        ?string $timestamp,
        ?string $signatureHeader,
        ?int $now = null,
    ): void {
        if ($id === null || $id === '' || $timestamp === null || $timestamp === '' || $signatureHeader === null || $signatureHeader === '') {
            throw InvalidWebhookSignature::missingHeaders();
        }

        if (preg_match('/^-?\d+$/', $timestamp) !== 1) {
            throw InvalidWebhookSignature::timestampOutOfTolerance('Webhook timestamp must be a numeric Unix timestamp.');
        }

        $parsedTimestamp = (int) $timestamp;
        $referenceTime = $now ?? time();
        $tolerance = $this->toleranceSeconds();

        if (abs($referenceTime - $parsedTimestamp) > $tolerance) {
            throw InvalidWebhookSignature::timestampOutOfTolerance();
        }

        $key = $this->decodeSecret($secret);
        $expectedDigest = $this->computeDigest($key, $id, $parsedTimestamp, $body);

        $parts = preg_split('/\s+/', trim($signatureHeader));
        if ($parts === false) {
            throw InvalidWebhookSignature::signatureMismatch();
        }

        foreach ($parts as $part) {
            if (! str_starts_with($part, self::SIGNATURE_VERSION_PREFIX)) {
                continue;
            }

            $candidate = substr($part, strlen(self::SIGNATURE_VERSION_PREFIX));
            if ($candidate !== '' && hash_equals($expectedDigest, $candidate)) {
                return;
            }
        }

        throw InvalidWebhookSignature::signatureMismatch();
    }

    private function decodeSecret(string $secret): string
    {
        if (! str_starts_with($secret, self::SECRET_PREFIX)) {
            throw InvalidWebhookSignature::invalidSecret();
        }

        $encoded = substr($secret, strlen(self::SECRET_PREFIX));
        if ($encoded === '') {
            throw InvalidWebhookSignature::invalidSecret();
        }

        $decoded = base64_decode($encoded, true);
        if ($decoded === false || $decoded === '') {
            throw InvalidWebhookSignature::invalidSecret();
        }

        return $decoded;
    }

    private function computeDigest(string $key, string $id, int $timestamp, string $body): string
    {
        $signedContent = "{$id}.{$timestamp}.{$body}";

        return base64_encode(hash_hmac('sha256', $signedContent, $key, true));
    }

    private function toleranceSeconds(): int
    {
        $configured = config('lnx-webhooks.tolerance_seconds', self::DEFAULT_TOLERANCE_SECONDS);

        return is_numeric($configured) ? (int) $configured : self::DEFAULT_TOLERANCE_SECONDS;
    }
}
