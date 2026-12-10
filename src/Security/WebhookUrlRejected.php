<?php

namespace Luinuxscl\LnxWebhooks\Security;

use RuntimeException;

/**
 * A webhook destination failed the SSRF guard.
 */
class WebhookUrlRejected extends RuntimeException {}
