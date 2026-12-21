<?php

namespace App\Customer\Offers;

use RuntimeException;

/**
 * The offer cannot go out: its Voucher is a draft, paused, ended, expired or out of copies, or loyalty is off for a
 * points offer. The message, for staff, says which.
 */
final class CannotGiveOffer extends RuntimeException {}
