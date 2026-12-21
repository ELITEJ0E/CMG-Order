<?php

namespace App\Messaging;

/**
 * A Broadcast's SMS as it is handed to the Customer API (K2c): the text, `RM0` and the brand first, the text for
 * Members without the Mobile App when the send puts a Voucher in Wallets they cannot open, and what fills each blank,
 * such as {{first_name}}. Each Member's values are filled in, and their opt-out link added, as their SMS goes out.
 */
final readonly class BroadcastSms
{
    /**
     * @param  array<string, Fill>  $fills  by blank, one for each blank either text holds
     */
    public function __construct(
        public SmsText $text,
        public ?SmsText $noApp = null,
        public array $fills = [],
        public ?int $offerIssueId = null,
    ) {}
}
