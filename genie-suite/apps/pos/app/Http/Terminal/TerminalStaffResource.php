<?php

namespace App\Http\Terminal;

use App\Domain\Staff\Permission;
use App\Http\Api\Timestamp;
use App\Models\Staff;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A staff member as a device keeps them offline, with their PIN's hash to check a PIN against.
 *
 * @mixin Staff
 */
final class TerminalStaffResource extends JsonResource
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
            /**
             * What the staff member may do on their own and approve for others; any other gated action needs a
             * manager's PIN (resources/contracts/rules/permissions.json).
             *
             * @var list<Permission>
             */
            'permissions' => $this->role->permissions(),
            /**
             * bcrypt, cost 10, `$2b$`: check a typed PIN against it offline (resources/contracts/rules/pins.json).
             *
             * @example $2b$10$wHk1o0bJ8m3c7yq3cO8Zxe1m0F3f4i5aC9b2Yp6sLrT0uVwXyZa1K
             */
            'pin_hash' => $this->pin_hash,
            /** @format date-time */
            'pin_changed_at' => Timestamp::format($this->pin_changed_at),
        ];
    }
}
