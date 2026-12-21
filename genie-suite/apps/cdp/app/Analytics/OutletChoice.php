<?php

namespace App\Analytics;

use App\Tenancy\TenantNotSet;
use App\Warehouse\LifecycleHistory;

/**
 * An analytics page's Outlets filter (CDP hi-fi v1.0 `shell.js` `wireDims`, `outlet-filter.html`; HITL 3 group A): the
 * outlets the Tenant has taken orders at, A to Z, and those picked in the URL's `outlets`, a comma separated list.
 * Every outlet, or none, is all of them (null): Clear shows every outlet rather than an empty page (the user, 2026-11-25). The CDP knows no regions, so the list is
 * flat; the names are the POS's, once it sends them, which the page's controller looks up (`OrderNames` is the
 * Customer API's, for its controllers only).
 */
final readonly class OutletChoice
{
    public function __construct(
        private LifecycleHistory $history,
    ) {}

    /**
     * @param  callable(list<string>): array<string, string>  $names  each outlet's name by its id, where known
     * @return array{options: list<array{id: string, name: string}>, picked: list<string>|null}
     *
     * @throws TenantNotSet
     */
    public function read(mixed $query, callable $names): array
    {
        $ids = $this->history->orders()->whereNotNull('outlet_id')->distinct()->orderBy('outlet_id')->pluck('outlet_id')
            ->map(fn (mixed $id): string => (string) $id)->all();
        $names = $names($ids);

        return [
            'options' => array_map(fn (string $id): array => ['id' => $id, 'name' => $names[$id] ?? $id], $ids),
            'picked' => self::picked($query, $ids),
        ];
    }

    /**
     * @param  list<string>  $ids  every outlet, in list order
     * @return list<string>|null the picked outlets in list order; null for all of them, or none
     */
    public static function picked(mixed $query, array $ids): ?array
    {
        if (! is_string($query) || $query === '') {
            return null;
        }

        $picked = array_values(array_intersect($ids, array_map('trim', explode(',', $query))));

        return $picked === [] || count($picked) === count($ids) ? null : $picked;
    }
}
