<?php

namespace App\Http\Admin;

use App\Models\Device;
use App\Models\Outlet;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class DeviceController
{
    /**
     * An outlet's devices.
     *
     * Every device paired to its counters, revoked ones too, the latest paired first.
     */
    public function index(Outlet $outlet): AnonymousResourceCollection
    {
        return DeviceResource::collection($outlet->devices()->orderByDesc('paired_at')->orderBy('id')->get());
    }

    /**
     * Revoke a device.
     *
     * Its token stops working at once: its next call is refused, and it must be paired again with a new code.
     */
    public function destroy(Device $device): DeviceResource
    {
        $device->revoke();

        return new DeviceResource($device);
    }
}
