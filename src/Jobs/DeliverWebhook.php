<?php

namespace Luinuxscl\LnxWebhooks\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class DeliverWebhook implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly int $deliveryId,
    ) {}

    public function handle(): void
    {
        // Implemented in Task 4.
    }
}
