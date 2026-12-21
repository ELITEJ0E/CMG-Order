<?php

declare(strict_types=1);

namespace App\Orders;

use RuntimeException;

/**
 * A refund by items comes to another amount than staff confirmed (the form's
 * `amount`, which its script works out), or they confirmed none (no script).
 * Nothing was written: staff confirm `$amount`, the server's figure, again.
 */
final class RefundNotConfirmed extends RuntimeException
{
    public function __construct(public readonly int $amount)
    {
        parent::__construct('The refund comes to another amount than the one confirmed.');
    }
}
