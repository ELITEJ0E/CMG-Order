<?php

namespace App\Messaging\Whatsapp;

/**
 * Why a WhatsApp did not reach its Member, as the Campaign page ranks them (prototype C14).
 */
enum WhatsappFailure: string
{
    /** Meta held it back: the Member had had their share of marketing messages from businesses. */
    case MarketingLimit = 'marketing_limit';
    /** The number has no WhatsApp: the Member is handed to the send's next channel (ADR-046). */
    case NotOnWhatsapp = 'not_on_whatsapp';
    case WrongNumber = 'wrong_number';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::MarketingLimit => 'Held back by Meta\'s marketing limit',
            self::NotOnWhatsapp => 'Number not on WhatsApp',
            self::WrongNumber => 'Wrong or inactive number',
            self::Other => 'Meta could not deliver it',
        };
    }

    /** Whether another channel may still reach the Member. */
    public function handsOn(): bool
    {
        return $this === self::NotOnWhatsapp;
    }
}
