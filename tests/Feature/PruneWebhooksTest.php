<?php

use Illuminate\Console\Scheduling\Event as ScheduledEvent;
use Illuminate\Console\Scheduling\Schedule;
use Luinuxscl\LnxWebhooks\Models\WebhookDelivery;
use Luinuxscl\LnxWebhooks\Models\WebhookEndpoint;

it('prunes deliveries older than the retention', function () {
    config(['lnx-webhooks.retention_days' => 30]);

    $endpoint = WebhookEndpoint::factory()->create();

    $old = WebhookDelivery::factory()->create(['endpoint_id' => $endpoint->id]);
    $old->forceFill(['created_at' => now()->subDays(31)])->save();

    $recent = WebhookDelivery::factory()->create(['endpoint_id' => $endpoint->id]);
    $recent->forceFill(['created_at' => now()->subDays(29)])->save();

    $this->artisan('webhooks:prune')->assertSuccessful();

    expect(WebhookDelivery::query()->count())->toBe(1)
        ->and(WebhookDelivery::query()->whereKey($recent->id)->exists())->toBeTrue()
        ->and(WebhookDelivery::query()->whereKey($old->id)->exists())->toBeFalse();
});

it('schedules webhooks:prune daily', function () {
    $events = collect(app(Schedule::class)->events())
        ->filter(fn (ScheduledEvent $event): bool => str_contains((string) $event->command, 'webhooks:prune'));

    expect($events)->toHaveCount(1)
        ->and($events->first()->expression)->toBe('0 0 * * *');
});
