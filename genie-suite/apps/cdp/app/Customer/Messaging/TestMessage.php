<?php

namespace App\Customer\Messaging;

use App\Customer\Push\PushLink;
use App\Messaging\Fill;
use App\Messaging\PushText;
use App\Messaging\SmsText;
use App\Messaging\Whatsapp\WhatsappText;

/**
 * A message as staff are writing it, to test on each channel it has (K2e): an SMS (`RM0` and the brand first), a push
 * and what it opens, a WhatsApp template's approved version. The SMS and the push fill the same blanks the WhatsApp
 * does; a test gives nothing, so a Voucher's blanks are filled by the caller as text.
 */
final readonly class TestMessage
{
    /**
     * @param  array<string, Fill>  $fills  by blank, for the SMS and the push (the WhatsApp's are its own)
     */
    public function __construct(
        public ?SmsText $sms = null,
        public ?PushText $push = null,
        public ?PushLink $link = null,
        public ?WhatsappText $whatsapp = null,
        public array $fills = [],
    ) {}
}
