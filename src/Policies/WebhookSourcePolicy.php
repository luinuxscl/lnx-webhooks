<?php

namespace Luinuxscl\LnxWebhooks\Policies;

use App\Models\User;
use Luinuxscl\LnxWebhooks\Models\WebhookSource;

/**
 * Inbound webhook sources are instance-wide: every source routes verified
 * events into module handlers for the whole application, so every action on
 * a source requires `lnx-webhooks.manage`.
 */
class WebhookSourcePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('lnx-webhooks.manage');
    }

    public function view(User $user, WebhookSource $source): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, WebhookSource $source): bool
    {
        return $this->viewAny($user);
    }

    public function delete(User $user, WebhookSource $source): bool
    {
        return $this->viewAny($user);
    }
}
