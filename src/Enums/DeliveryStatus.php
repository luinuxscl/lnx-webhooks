<?php

namespace Luinuxscl\LnxWebhooks\Enums;

/**
 * The lifecycle of one outbound webhook delivery.
 */
enum DeliveryStatus: string
{
    case Pending = 'pending';

    case Succeeded = 'succeeded';

    case Failed = 'failed';
}
