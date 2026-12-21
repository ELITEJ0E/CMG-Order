<?php

namespace App\Devices;

use Illuminate\Support\Carbon;

/**
 * A pairing code as it is shown once: the code itself is never kept.
 */
final readonly class IssuedPairingCode
{
    public function __construct(public string $code, public Carbon $expiresAt) {}
}
