<?php

namespace Luinuxscl\LnxWebhooks\Handlers;

interface WebhookHandler
{
    public function handle(ReceivedWebhook $webhook): void;
}
