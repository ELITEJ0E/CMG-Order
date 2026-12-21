<?php

namespace App\Messaging;

/**
 * Whether the dev-only Fake phone screen is on (slice 9, D14): only while a fake gateway stands in for a real one, SMS,
 * push (slice 9c) or WhatsApp (K2b), and never in production.
 */
final class FakePhone
{
    public static function available(): bool
    {
        return self::sms() || self::push() || self::whatsapp();
    }

    public static function whatsapp(): bool
    {
        return ! app()->isProduction() && config('cdp.whatsapp.gateway') === 'fake';
    }

    public static function sms(): bool
    {
        return ! app()->isProduction() && in_array('fake', (array) config('cdp.sms.gateways'), true);
    }

    public static function push(): bool
    {
        return ! app()->isProduction() && in_array('fake', (array) config('cdp.push.gateways'), true);
    }
}
