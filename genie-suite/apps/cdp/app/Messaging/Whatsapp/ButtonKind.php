<?php

namespace App\Messaging\Whatsapp;

/**
 * What a template's button does when the Member taps it.
 */
enum ButtonKind: string
{
    /** Opens the Member's Voucher in the app. */
    case Voucher = 'voucher';
    /** Opens a web page. */
    case Url = 'url';
    /** Calls a phone number. */
    case Call = 'call';
    /** Stops the Tenant's WhatsApp marketing messages to the Member. */
    case OptOut = 'optout';

    public function defaultText(): string
    {
        return match ($this) {
            self::Voucher => 'View voucher',
            self::Url => 'Order now',
            self::Call => 'Call us',
            self::OptOut => 'Stop promotions',
        };
    }
}
