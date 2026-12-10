<?php

namespace Luinuxscl\LnxWebhooks\Policies;

use App\Models\User;
use Luinuxscl\LnxWebhooks\Models\WebhookEndpoint;

/**
 * Outbound webhooks are instance-wide: they receive every record of their
 * subscribed events without an owner filter, so every action on an endpoint
 * requires `lnx-webhooks.manage`.
 */
class WebhookEndpointPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('lnx-webhooks.manage');
    }

    public function view(User $user, WebhookEndpoint $endpoint): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, WebhookEndpoint $endpoint): bool
    {
        return $this->viewAny($user);
    }

    public function delete(User $user, WebhookEndpoint $endpoint): bool
    {
        return $this->viewAny($user);
    }
}
