<?php

namespace App\Http\Admin;

use App\Http\Api\Timestamp;
use App\Models\Outlet;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Outlet
 */
final class OutletResource extends JsonResource
{
    public static $wrap = null;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            /**
             * The `outlet_id` the CDP and the data pipeline see.
             *
             * @format uuid
             */
            'id' => $this->id,
            /** @example MVM */
            'code' => $this->code,
            /** @example Mid Valley Megamall */
            'name' => $this->name,
            /**
             * An IANA zone: the outlet's business day runs in it.
             *
             * @example Asia/Kuala_Lumpur
             */
            'timezone' => $this->timezone,
            /**
             * The supplier it sells as (B14a), or null: then it offers no full tax invoices.
             *
             * @format uuid
             */
            'supplier_id' => $this->supplier_id,
            /** False once deactivated: its devices were revoked, and none can pair to it. */
            'active' => $this->active,
            /** @format date-time */
            'created_at' => Timestamp::format($this->created_at),
            /** @format date-time */
            'updated_at' => Timestamp::format($this->updated_at),
        ];
    }
}
