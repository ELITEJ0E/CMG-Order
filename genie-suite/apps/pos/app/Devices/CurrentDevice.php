<?php

namespace App\Devices;

use App\Models\Device;
use LogicException;

/**
 * The device a terminal request comes from, once AuthenticateDevice has checked its token. A scoped singleton, so it
 * starts empty for every request.
 */
final class CurrentDevice
{
    private ?Device $device = null;

    public function set(Device $device): void
    {
        $this->device = $device;
    }

    public function has(): bool
    {
        return $this->device !== null;
    }

    public function get(): Device
    {
        return $this->device ?? throw new LogicException('No device has signed in to this request.');
    }
}
