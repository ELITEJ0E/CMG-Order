<?php

namespace App\Customer\Push;

/**
 * Where tapping a push leads in the app (slice 9c, D15).
 */
enum PushOpens: string
{
    /** The Voucher the Campaign or Automation put in the Member's Wallet. */
    case Voucher = 'voucher';

    /** The profile to complete, for a profile offer. */
    case Profile = 'profile';

    /** The app's home, with no offer. */
    case Home = 'home';
}
