<?php

namespace App\Services\Sales;

use App\Services\Dashboard\Mart\Mart;

/**
 * What a sales mix splits net sales by, and where that split lives.
 */
enum SalesMixLens: string
{
    case Channel = 'channel';
    case OrderType = 'order-type';
    case Daypart = 'daypart';
    case PaymentMethod = 'payment-method';

    /**
     * The dayparts, by hour of the day (hi-fi v0.1, HITL 18 b); any other hour
     * is Late (22:00–06:00). The same hours as `DAYPARTS` in `lib/hours.ts`.
     */
    private const DAYPARTS = [
        'breakfast' => ['label' => 'Breakfast', 'from' => 6, 'to' => 10],
        'lunch' => ['label' => 'Lunch', 'from' => 11, 'to' => 14],
        'tea' => ['label' => 'Tea', 'from' => 15, 'to' => 17],
        'dinner' => ['label' => 'Dinner', 'from' => 18, 'to' => 21],
    ];

    /** The mix's page under /sales (hi-fi v0.1 section ids). */
    public function path(): string
    {
        return match ($this) {
            self::Channel => 'channels',
            self::OrderType => 'order-types',
            self::Daypart => 'dayparts',
            self::PaymentMethod => 'payment-methods',
        };
    }

    public static function fromPath(string $path): ?self
    {
        foreach (self::cases() as $lens) {
            if ($lens->path() === $path) {
                return $lens;
            }
        }

        return null;
    }

    /**
     * What each segment's page row names beside its figures: a channel's or
     * an order type's busiest daypart, a daypart's top order type. The
     * payment method mart has no order type or hour, so it names none.
     */
    public function topBy(): ?self
    {
        return match ($this) {
            self::Channel, self::OrderType => self::Daypart,
            self::Daypart => self::OrderType,
            self::PaymentMethod => null,
        };
    }

    /**
     * The order of a mix whose segments have one of their own (the day's
     * dayparts); null ranks by net sales.
     *
     * @return list<string>|null
     */
    public function fixedOrder(): ?array
    {
        return $this === self::Daypart ? [...array_keys(self::DAYPARTS), 'late'] : null;
    }

    /** Daily or hourly, never monthly, so the period and its comparison cover exactly their days. */
    public function mart(): Mart
    {
        return match ($this) {
            self::Channel, self::OrderType => Mart::DailySales,
            self::Daypart => Mart::HourlySales,
            self::PaymentMethod => Mart::DailySalesByPaymentMethod,
        };
    }

    /** The SQL expression a row is grouped by. */
    public function keyExpression(): string
    {
        return match ($this) {
            self::Channel => 'channel',
            self::OrderType => 'order_type',
            self::PaymentMethod => 'payment_method',
            self::Daypart => 'CASE '.collect(self::DAYPARTS)
                ->map(fn (array $part, string $key) => "WHEN hour BETWEEN {$part['from']} AND {$part['to']} THEN '{$key}'")
                ->implode(' ')." ELSE 'late' END",
        };
    }

    /** The SQL expression for a row's display name, when the mart carries one. */
    public function labelExpression(): ?string
    {
        return match ($this) {
            self::Channel => 'MAX(channel_display)',
            self::OrderType => 'MAX(order_type_display)',
            self::Daypart, self::PaymentMethod => null,
        };
    }

    public function label(string $key, ?string $display): string
    {
        if ($this === self::Daypart) {
            return self::DAYPARTS[$key]['label'] ?? 'Late';
        }

        return filled($display) ? $display : $key;
    }
}
