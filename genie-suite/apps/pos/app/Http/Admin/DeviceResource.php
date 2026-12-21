<?php

namespace App\Http\Admin;

use App\Http\Api\Timestamp;
use App\Models\Device;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Device
 */
final class DeviceResource extends JsonResource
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
            /** @format uuid */
            'outlet_id' => $this->outlet_id,
            /** @format uuid */
            'counter_id' => $this->counter_id,
            /**
             * As the device named itself when it paired.
             *
             * @example Counter 1 tablet
             */
            'name' => $this->name,
            /** @example android */
            'platform' => $this->platform,
            /**
             * The app build the device last called with (`<version>+<build>`); as paired until its first call.
             *
             * @example 1.0.0
             */
            'app_version' => $this->app_version,
            /** @format date-time */
            'paired_at' => Timestamp::format($this->paired_at),
            /**
             * When it last called the terminal API, to the minute; null before its first call after pairing.
             *
             * @format date-time
             */
            'last_seen_at' => Timestamp::nullable($this->last_seen_at),
            /**
             * When it was revoked, by itself or with its counter or outlet; its token no longer works. Null while it
             * is in use.
             *
             * @format date-time
             */
            'revoked_at' => Timestamp::nullable($this->revoked_at),
        ];
    }
}
