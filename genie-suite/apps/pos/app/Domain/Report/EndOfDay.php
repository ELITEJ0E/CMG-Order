<?php

declare(strict_types=1);

namespace App\Domain\Report;

/**
 * The end-of-day checks before a business day is closed (B7, the prototype's g01): what is still open, as the server
 * has it from every counter.
 *
 * - Blocking, in order: `orders_cleared` (the day's orders still open or held), `kitchen_cleared` (the day's kitchen
 *   rounds not collected, B12a: the prototype's "Kitchen & pickup orders cleared"), `drawers_counted` (its drawer
 *   sessions not counted) and `staff_clocked_out` (its clock entries not ended). Any failing one refuses the close,
 *   unless a manager closes with a reason.
 * - Never failing: `cash_pickups` (how many, and their total, for the record) and `card_settlement`: the card
 *   terminal settles its own batch (the prototype's "Auto"), so there is nothing to check yet.
 *
 * Each check is `{code, blocking, passed, count, total, items, note}`: `total` in sen where it adds up money, `items`
 * what failed it.
 */
final class EndOfDay
{
    public const ORDERS_CLEARED = 'orders_cleared';

    public const KITCHEN_CLEARED = 'kitchen_cleared';

    public const DRAWERS_COUNTED = 'drawers_counted';

    public const STAFF_CLOCKED_OUT = 'staff_clocked_out';

    public const CASH_PICKUPS = 'cash_pickups';

    public const CARD_SETTLEMENT = 'card_settlement';

    /**
     * @param  list<array{order_id: string, display_number: string, status: string, total: int}>  $openOrders
     * @param  list<array{order_id: string, display_number: string, round_id: string, status: string}>  $inKitchen  each round not collected
     * @param  list<array{drawer_session_id: string, counter: array<string, mixed>, expected: int}>  $openDrawers
     * @param  list<array{clock_entry_id: string, staff_id: string, name: string, clocked_in_at: string}>  $clockedIn
     * @param  list<int>  $pickups  each pickup's amount, in sen
     * @return list<array<string, mixed>>
     */
    public static function checks(array $openOrders, array $inKitchen, array $openDrawers, array $clockedIn, array $pickups): array
    {
        return [
            self::blocking(self::ORDERS_CLEARED, $openOrders, array_sum(array_column($openOrders, 'total'))),
            self::blocking(self::KITCHEN_CLEARED, $inKitchen, null),
            self::blocking(self::DRAWERS_COUNTED, $openDrawers, array_sum(array_column($openDrawers, 'expected'))),
            self::blocking(self::STAFF_CLOCKED_OUT, $clockedIn, null),
            ['code' => self::CASH_PICKUPS, 'blocking' => false, 'passed' => true, 'count' => count($pickups), 'total' => array_sum($pickups), 'items' => [], 'note' => null],
            [
                'code' => self::CARD_SETTLEMENT,
                'blocking' => false,
                'passed' => true,
                'count' => 0,
                'total' => null,
                'items' => [],
                'note' => 'The card terminal settles its own batch.',
            ],
        ];
    }

    /**
     * The blocking checks that fail.
     *
     * @param  list<array<string, mixed>>  $checks
     * @return list<array<string, mixed>>
     */
    public static function failing(array $checks): array
    {
        return array_values(array_filter($checks, fn (array $check) => $check['blocking'] && ! $check['passed']));
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return array<string, mixed>
     */
    private static function blocking(string $code, array $items, ?int $total): array
    {
        return ['code' => $code, 'blocking' => true, 'passed' => $items === [], 'count' => count($items), 'total' => $total, 'items' => $items, 'note' => null];
    }
}
