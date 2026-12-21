<?php

namespace App\Customer\Messaging;

/**
 * Why a Delivery was skipped rather than sent (slice 10, D10; slice 9c, D11).
 */
enum SkipReason: string
{
    /** The Member had no consent for the channel when the job ran (slice 9, B3). */
    case NoConsent = 'no_consent';

    /** The Member had had the Tenant's frequency cap of marketing messages already, on any channel (slice 9c, D13). */
    case Capped = 'capped';

    /** A push: the Member had no active phone with the app (slice 9c, D8). */
    case NoDevice = 'no_device';

    /** A push: the Tenant does not have the mobile app (slice 9c, D11). */
    case NoMobileApp = 'no_mobile_app';

    /** Its Campaign ended before it went out (K2e). */
    case Cancelled = 'cancelled';
}
