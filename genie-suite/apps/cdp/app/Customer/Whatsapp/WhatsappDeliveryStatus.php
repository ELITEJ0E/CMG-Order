<?php

namespace App\Customer\Whatsapp;

/**
 * Where one WhatsApp to one Member is (K2b): queued, claimed by a job (sending), taken by the provider (sent), and then
 * delivered or failed as Meta reports; or skipped before it was sent.
 */
enum WhatsappDeliveryStatus: string
{
    case Queued = 'queued';
    case Sending = 'sending';
    case Sent = 'sent';
    case Delivered = 'delivered';
    case Failed = 'failed';
    case Skipped = 'skipped';
}
