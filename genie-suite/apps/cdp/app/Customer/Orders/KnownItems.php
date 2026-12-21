<?php

namespace App\Customer\Orders;

use App\Customer\CustomerDatabase;
use App\Tenancy\CurrentTenant;

/**
 * The current Tenant's menu items as the CDP knows them: every item ID an order line has carried, with its category
 * (should two lines disagree, the first by ID stands, as MemberRecord's top items read it), each named when
 * OrderNames has a name and by its ID until then. The CDP keeps no menu of its own: the POS menu API (contract §5)
 * will fill in the names, and nothing here changes.
 */
final class KnownItems
{
    /**
     * Rather than read every order line, it steps through the Tenant's items in `pos_order_lines`' (tenant, item,
     * category) index one at a time, and reads each one's first category from the same index: a few reads an item,
     * however many orders there are (as OrderLedger reads a column's values).
     *
     * Those with no category come first, then by category, each by name.
     *
     * @return list<array{id: string, name: string, category: string|null}>
     */
    public function all(): array
    {
        $tenant = app(CurrentTenant::class)->id();
        $rows = collect(CustomerDatabase::connection()->select(<<<'SQL'
            with recursive items (item_id) as (
                (select item_id from pos_order_lines where tenant_id = ? order by item_id limit 1)
                union all
                select (
                    select item_id from pos_order_lines where tenant_id = ? and item_id > items.item_id order by item_id limit 1
                )
                from items
                where items.item_id is not null
            )
            select item_id, (
                select min(category_id) from pos_order_lines where tenant_id = ? and item_id = items.item_id
            ) as category_id
            from items
            where item_id is not null
            SQL, [$tenant, $tenant, $tenant]));
        $names = app(OrderNames::class)->of(
            [],
            $rows->pluck('item_id')->all(),
            $rows->pluck('category_id')->filter()->unique()->values()->all(),
        );

        return $rows
            ->map(fn (object $row): array => [
                'id' => $row->item_id,
                'name' => $names['items'][$row->item_id] ?? $row->item_id,
                'category' => $row->category_id === null ? null : ($names['categories'][$row->category_id] ?? $row->category_id),
            ])
            ->sort(fn (array $a, array $b): int => ($a['category'] !== null) <=> ($b['category'] !== null)
                ?: strnatcasecmp($a['category'] ?? '', $b['category'] ?? '')
                ?: strnatcasecmp($a['name'], $b['name'])
                ?: strcmp($a['id'], $b['id']))
            ->values()
            ->all();
    }
}
