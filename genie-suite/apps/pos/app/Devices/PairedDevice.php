<?php

namespace App\Devices;

use App\Models\Device;

/**
 * A device a pairing code paired, with its token, shown this once. `replayed` when this was a retry of the pairing
 * request: the device's token was issued again, and the one before it no longer works.
 */
final readonly class PairedDevice
{
    public function __construct(public Device $device, public string $token, public bool $replayed) {}
}
