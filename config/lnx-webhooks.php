<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Outbound & inbound webhooks (Standard Webhooks)
    |--------------------------------------------------------------------------
    |
    | Webhooks push domain events to external receivers and accept signed
    | inbound events, signed according to the Standard Webhooks v1 spec.
    | The feature ships off: `WEBHOOKS_ENABLED` turns delivery on and
    | `lnx-webhooks.manage` gates the administration UI; nothing leaves the
    | instance until an administrator sets an endpoint up.
    |
    | `allow_private` relaxes the SSRF guard for installations that deliver to
    | their own network; `timeout` bounds every HTTP attempt; an endpoint that
    | fails `max_consecutive_failures` deliveries in a row disables itself;
    | `webhooks:prune` deletes records older than `retention_days`;
    | `tolerance_seconds` bounds timestamp skew on signature verification.
    |
    */

    'enabled' => (bool) env('WEBHOOKS_ENABLED', false),
    'allow_private' => (bool) env('WEBHOOKS_ALLOW_PRIVATE', false),
    'timeout' => 10,
    'max_consecutive_failures' => 20,
    'retention_days' => (int) env('WEBHOOKS_RETENTION_DAYS', 30),
    'tolerance_seconds' => 300,

];
