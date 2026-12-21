<?php

namespace App\Http\Terminal;

use App\Devices\CurrentDevice;

final class DeviceController
{
    /**
     * This device.
     *
     * Who the device is, as pairing answered, without the token. A device can call it at start-up to check it is
     * still paired: a revoked device gets `invalid_device_token`.
     */
    public function __invoke(CurrentDevice $device): DeviceIdentityResource
    {
        return new DeviceIdentityResource($device->get());
    }
}
