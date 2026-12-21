<?php

namespace App\Services\Cards;

use App\Data\Cards\CardId;
use App\Services\Dashboard\DashboardFilters;

/**
 * One family of cards (card-registry.md, Loading it, 1): a thin adapter over
 * the service its page calls today, which picks each card's figures from it.
 * Its cards are `available` once it is listed in CardAdapters::FAMILIES.
 */
interface CardAdapter
{
    /**
     * The cards this family draws.
     *
     * @return list<CardId>
     */
    public static function cards(): array;

    /**
     * The figures of `$cards`, all of this family, under `$filters`, keyed by
     * card id. Cards that share a service read it once.
     *
     * @param  non-empty-list<CardId>  $cards
     * @return array<string, mixed>
     */
    public function resolve(array $cards, DashboardFilters $filters): array;
}
