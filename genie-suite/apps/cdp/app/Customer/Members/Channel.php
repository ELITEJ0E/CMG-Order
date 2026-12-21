<?php

namespace App\Customer\Members;

/**
 * A way of messaging a Member. Each one needs its own consent.
 */
enum Channel: string
{
    case Sms = 'sms';
    case Email = 'email';
    case Whatsapp = 'whatsapp';
    /** A notification on the phones where the Member uses the mobile app (slice 9c). Only the app asks for it (D2). */
    case Push = 'push';

    /**
     * The channels a sign-up asks about where the customer joins: POS and the mini program never ask for push, so
     * their sign-ups record no push consent (slice 9c, D9).
     *
     * @return list<self>
     */
    public static function askedAt(JoinSource $source): array
    {
        return $source === JoinSource::App ? self::cases() : [self::Sms, self::Email, self::Whatsapp];
    }
}
