<?php

use App\Support\Permissions\PermissionRegistry;

it('registers the package', function () {
    expect(config('lnx-webhooks.enabled'))->toBeFalse()
        ->and(config('lnx-webhooks.tolerance_seconds'))->toBe(300)
        ->and(config('lnx-webhooks.max_consecutive_failures'))->toBe(20)
        ->and(app(PermissionRegistry::class)->all())->toContain('lnx-webhooks.manage');
});
