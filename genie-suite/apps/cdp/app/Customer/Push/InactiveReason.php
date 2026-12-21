<?php

namespace App\Customer\Push;

/**
 * Why a phone gets no push (slice 9c, D7).
 */
enum InactiveReason: string
{
    /** The app had not sent its token for 60 days when the weekly job ran (D20). */
    case Stale = 'stale';

    /** The provider said the token is no longer valid: the app was uninstalled, or the token replaced. */
    case Rejected = 'rejected';

    /** The Member signed out of the app on it. */
    case SignedOut = 'signed_out';
}
