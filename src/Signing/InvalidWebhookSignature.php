<?php

namespace Luinuxscl\LnxWebhooks\Signing;

use RuntimeException;
use Throwable;

/**
 * Excepción lanzada cuando falla la firma o verificación Standard Webhooks v1.
 */
class InvalidWebhookSignature extends RuntimeException
{
    public const REASON_MISSING_HEADERS = 'missing_headers';

    public const REASON_TIMESTAMP_OUT_OF_TOLERANCE = 'timestamp_out_of_tolerance';

    public const REASON_SIGNATURE_MISMATCH = 'signature_mismatch';

    public const REASON_INVALID_SECRET = 'invalid_secret';

    public function __construct(
        public readonly string $reason,
        string $message = '',
        int $code = 0,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $code, $previous);
    }

    public static function missingHeaders(string $message = 'Missing required webhook signature headers.'): self
    {
        return new self(self::REASON_MISSING_HEADERS, $message);
    }

    public static function timestampOutOfTolerance(string $message = 'Webhook timestamp is outside the allowed tolerance.'): self
    {
        return new self(self::REASON_TIMESTAMP_OUT_OF_TOLERANCE, $message);
    }

    public static function signatureMismatch(string $message = 'Webhook signature verification failed.'): self
    {
        return new self(self::REASON_SIGNATURE_MISMATCH, $message);
    }

    public static function invalidSecret(string $message = 'Invalid webhook signing secret.'): self
    {
        return new self(self::REASON_INVALID_SECRET, $message);
    }
}
