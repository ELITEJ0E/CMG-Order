<?php

namespace App\Customer\Consumer\Http;

use App\Customer\Loyalty\PointsToCash;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The points a signed-in Member chooses to spend on a mini program order, whose bill is the Mini Program Backend's
 * (ADR-029, ADR-031).
 */
final class HoldPointsRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            /** The `sub` of the customer's Member Token. */
            'member_id' => ['required', 'uuid'],
            /** The mini program's ID for the order, the same as its `OrderCompleted`'s `pos_order_id`. */
            'order_id' => ['required', 'uuid'],
            /**
             * @example OUT-12
             */
            'outlet_id' => ['required', 'string', 'max:100'],
            /** In sen: the order's bill before tax and before any points, which the discount cannot exceed. */
            'amount_due' => ['required', 'integer', 'min:0', 'max:100000000'],
            /** In whole units of the programme's `points_per_unit`, at least `min_units` of them. */
            'points' => ['required', 'integer', 'min:1', 'max:100000000'],
            /**
             * Until when to hold the points, at most 72 hours ahead: for a Pickup to be paid at the counter, say.
             * Two hours from now when left out.
             */
            'hold_until' => ['nullable', 'date', 'after:now', 'before_or_equal:'.now()->addHours(PointsToCash::MAX_HOLD_HOURS)->toIso8601String()],
        ];
    }

    public function holdUntil(): ?CarbonImmutable
    {
        return $this->filled('hold_until') ? CarbonImmutable::parse($this->string('hold_until')->toString())->utc() : null;
    }
}
