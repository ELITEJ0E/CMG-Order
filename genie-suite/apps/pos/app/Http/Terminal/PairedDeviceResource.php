<?php

namespace App\Http\Terminal;

use App\Devices\PairedDevice;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A device just paired: its token, shown this once, and who it is, as GET /device says.
 *
 * @property PairedDevice $resource
 */
final class PairedDeviceResource extends JsonResource
{
    public static $wrap = null;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            /**
             * The device's credential: send it as `Authorization: Bearer <token>` on every other terminal call. Keep it
             * in encrypted storage (the Android Keystore); it is not shown again.
             *
             * @example posd_3q2-7wE0Yb8Kx1mJm2nC7xH0bq9sFQ4Lr0xk6r8oQm7d1P2u5e3Vw
             */
            'device_token' => $this->resource->token,
            ...(new DeviceIdentityResource($this->resource->device))->toArray($request),
        ];
    }
}
