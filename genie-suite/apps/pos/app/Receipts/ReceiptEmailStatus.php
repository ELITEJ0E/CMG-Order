<?php

namespace App\Receipts;

/** Where an email receipt is: waiting for its mail, sent, or failed for good. Its address is kept only while pending. */
enum ReceiptEmailStatus: string
{
    case Pending = 'pending';
    case Sent = 'sent';
    case Failed = 'failed';
}
