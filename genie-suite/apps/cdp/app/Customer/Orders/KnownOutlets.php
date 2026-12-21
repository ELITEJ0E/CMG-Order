<?php

namespace App\Customer\Orders;

use App\Customer\Members\Member;

/**
 * The current Tenant's outlets as the CDP knows them (HITL 60): every outlet ID an order or a Member's join has carried,
 * with its name when OrderNames has one. The CDP keeps no outlet list of its own: the POS's (contract §5) will fill in
 * the names, and a match by name then works with no change here.
 */
final class KnownOutlets
{
    /**
     * @return array<string, string|null> each outlet's ID and its name, null while it has none
     */
    public function all(): array
    {
        $ids = PosOrder::query()->toBase()->distinct()->pluck('outlet_id')
            ->merge(Member::query()->toBase()->whereNotNull('joined_outlet_id')->distinct()->pluck('joined_outlet_id'))
            ->unique()->sort()->values()->all();
        $names = app(OrderNames::class)->of($ids)['outlets'];

        return array_combine($ids, array_map(fn (string $id): ?string => $names[$id] ?? null, $ids));
    }

    /**
     * The outlet a file's cell names, by its ID or its name, ignoring case and spaces at either end: null when none
     * does, or when the name is two outlets' (it can't be told which).
     *
     * @param  array<string, string|null>  $outlets  as all() gives them
     */
    public static function match(string $given, array $outlets): ?string
    {
        $key = mb_strtolower(trim($given));

        if ($key === '') {
            return null;
        }

        foreach (array_keys($outlets) as $id) {
            if (mb_strtolower($id) === $key) {
                return $id;
            }
        }

        $named = array_keys(array_filter($outlets, fn (?string $name): bool => $name !== null && mb_strtolower(trim($name)) === $key));

        return count($named) === 1 ? $named[0] : null;
    }
}
