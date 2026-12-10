<?php

namespace Luinuxscl\LnxWebhooks\Console;

use Illuminate\Console\Command;
use Luinuxscl\LnxWebhooks\Models\WebhookDelivery;
use Luinuxscl\LnxWebhooks\Models\WebhookReceipt;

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

        $cutoff = now()->subDays($days);

        $deletedDeliveries = WebhookDelivery::query()
            ->where('created_at', '<=', $cutoff)
            ->delete();

        $deletedReceipts = WebhookReceipt::query()
            ->where('created_at', '<=', $cutoff)
            ->delete();

        $this->components->info("Webhook deliveries pruned: {$deletedDeliveries} rows older than {$days} days.");
        $this->components->info("Webhook receipts pruned: {$deletedReceipts} rows older than {$days} days.");

        return self::SUCCESS;
    }
}
