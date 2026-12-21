<?php

namespace App\Customer\Consumer\Http;

use App\Customer\Consumer\ConsumerClient;
use App\Customer\Loyalty\LoyaltyChannel;
use App\Customer\Loyalty\ProgrammeVersion;
use App\Customer\Pos\Http\LoyaltyProgrammeResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The loyalty programme as POS reads it, plus the points-to-cash terms on the calling backend's orders.
 *
 * @mixin ProgrammeVersion
 */
final class ProgrammeResource extends JsonResource
{
    public static $wrap = null;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            ...(new LoyaltyProgrammeResource($this->resource))->toArray($request),
            /**
             * What points are spent at as money off on this backend's orders: each `points_per_unit` points take
             * `unit_value` sen off the bill before tax, in whole units, at least `min_units` of them, and at most
             * `max_share` percent of the order's `amount_due`. Null when the programme is off, points-to-cash is off,
             * or the Tenant doesn't let points be spent on this backend's orders: a hold would be refused.
             */
            'points_to_cash' => $this->offersPointsToCashIn(LoyaltyChannel::ofClient(ConsumerClient::of($request))) ? [
                'points_per_unit' => $this->redemption_points,
                'unit_value' => $this->redemption_unit,
                'min_units' => $this->minimum_units,
                'max_share' => $this->spend_max_share,
            ] : null,
        ];
    }
}
