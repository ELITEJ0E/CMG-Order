<?php

namespace App\Http\Admin;

use App\Http\Api\Timestamp;
use App\Models\Outlet;
use App\Models\Staff;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A staff member as the admin API shows them: never their PIN or its hash.
 *
 * @mixin Staff
 */
final class StaffResource extends JsonResource
{
    public static $wrap = null;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            /** @format uuid */
            'id' => $this->id,
            /** @example HH-0142 */
            'code' => $this->code,
            /** @example Aisyah Rahman */
            'name' => $this->name,
            /**
             * As the staff chip and the staff switcher show it.
             *
             * @example Aisyah R.
             */
            'short_name' => $this->short_name,
            'role' => $this->role,
            /** The outlets the staff member works at, and so signs in at. */
            'outlet_ids' => $this->outlets->map(fn (Outlet $outlet): string => $outlet->id)->sort()->values()->all(),
            /** False once deactivated: devices drop them at their next sync. */
            'active' => $this->active,
            /** @format date-time */
            'pin_changed_at' => Timestamp::format($this->pin_changed_at),
            /**
             * Until when changing the PIN on a device is locked after 5 wrong current PINs; null when it is not. Setting
             * the PIN here ends it.
             *
             * @format date-time
             */
            'pin_locked_until' => $this->pin_locked_until?->isFuture() ? Timestamp::nullable($this->pin_locked_until) : null,
            /** @format date-time */
            'created_at' => Timestamp::format($this->created_at),
            /** @format date-time */
            'updated_at' => Timestamp::format($this->updated_at),
        ];
    }
}
