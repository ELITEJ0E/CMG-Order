<?php

declare(strict_types=1);

namespace Genie\Shared\Rewards;

/**
 * Whether (and on what) a customer still earns points when they pay with points.
 * Set per business in Portal → Settings → Rewards (`businesses.points_earn_when_redeeming`).
 *
 *   full — earn on the full subtotal, as if no points were used
 *   paid — earn only on the part of the subtotal not covered by points
 *   none — no points for an order where points were used
 *
 * Orders without points used always earn on the subtotal. Points = floor(base × rate),
 * where rate = points per 1 currency unit (`businesses.points_earn_rate`).
 * The mini program mirrors this in checkout (earnPoints()).
 */
enum PointsEarnRule: string
{
    case Full = 'full';
    case Paid = 'paid';
    case None = 'none';

    public const DEFAULT = self::Full;

    public function label(): string
    {
        return match ($this) {
            self::Full => 'Earn on the full order',
            self::Paid => 'Earn only on the amount not paid with points',
            self::None => 'No points when points are used',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Full => 'Using points doesn\'t change what the customer earns.',
            self::Paid => 'E.g. RM30 order with RM10 paid by points earns on RM20.',
            self::None => 'Customers earn nothing on an order where they redeem points.',
        };
    }

    /**
     * Points earned for an order.
     *
     * @param  float  $subtotal  items total before charges and discounts
     * @param  float  $pointsDiscount  amount paid with points (0 if none)
     * @param  float  $rate  points per 1 currency unit
     */
    public function earn(float $subtotal, float $pointsDiscount, float $rate): int
    {
        $base = match (true) {
            $pointsDiscount <= 0 => $subtotal,
            $this === self::Full => $subtotal,
            $this === self::Paid => max(0.0, $subtotal - $pointsDiscount),
            default => 0.0,
        };

        return (int) floor(round($base * max(0.0, $rate), 6));
    }

    /**
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $c) => $c->value, self::cases());
    }
}
