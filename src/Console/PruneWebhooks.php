<?php

namespace Luinuxscl\LnxWebhooks\Console;

use Illuminate\Console\Command;
use Luinuxscl\LnxWebhooks\Models\WebhookDelivery;

/**
 * Delete the webhook delivery log past its retention window.
 */
class PruneWebhooks extends Command
{
    /**
     * @var string
     */
    protected $signature = 'webhooks:prune';

    /**
     * @var string
     */
    protected $description = 'Delete webhook deliveries older than the configured retention days';

    public function handle(): int
    {
        $days = max(0, (int) config('lnx-webhooks.retention_days', 30));

        $deleted = WebhookDelivery::query()
            ->where('created_at', '<=', now()->subDays($days))
            ->delete();

        $this->components->info("Webhook deliveries pruned: {$deleted} rows older than {$days} days.");

        return self::SUCCESS;
    }
}
