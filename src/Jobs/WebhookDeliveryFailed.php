<?php

namespace Luinuxscl\LnxWebhooks\Jobs;

use RuntimeException;

/**
 * A webhook delivery attempt ended in a non-2xx response or connection error.
 *
 * Thrown by the delivery job while its retry budget still has attempts left,
 * so the queue retries with the declared backoff. The final attempt closes the
 * delivery as `failed` instead of throwing.
 */
class WebhookDeliveryFailed extends RuntimeException {}
