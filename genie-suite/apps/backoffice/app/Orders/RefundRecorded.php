<?php

declare(strict_types=1);

namespace App\Orders;

use RuntimeException;

/**
 * A refund with this ID (the form's `refund_id`) is recorded already: the form
 * was posted twice. Nothing new was written. `$otherOrder` when it was recorded
 * on another order (a forged or reused ID).
 */
final class RefundRecorded extends RuntimeException
{
    public function __construct(public readonly bool $otherOrder = false)
    {
        parent::__construct('This refund was recorded already.');
    }
}
