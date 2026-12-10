<?php

namespace Luinuxscl\LnxWebhooks\Enums;

/**
 * The lifecycle of one inbound webhook receipt.
 */
enum ReceiptStatus: string
{
    case Received = 'received';

    case Processed = 'processed';

    case Failed = 'failed';

    case Unhandled = 'unhandled';
}
