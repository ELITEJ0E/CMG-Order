<?php

namespace App\Customer\Orders;

/**
 * The names of the IDs an order carries (slice 12d, D1, D13): its outlet, and its lines' items and categories. No
 * producer sends them yet, so every ID shows as itself. When the POS menu API and an outlet list exist (POS contract
 * §5), they fill these in here, and nothing that shows an order changes.
 */
final readonly class OrderNames
{
    /**
     * @param  list<string>  $outletIds
     * @param  list<string>  $itemIds
     * @param  list<string>  $categoryIds
     * @return array{outlets: array<string, string>, items: array<string, string>, categories: array<string, string>}
     */
    public function of(array $outletIds = [], array $itemIds = [], array $categoryIds = []): array
    {
        return ['outlets' => [], 'items' => [], 'categories' => []];
    }
}
