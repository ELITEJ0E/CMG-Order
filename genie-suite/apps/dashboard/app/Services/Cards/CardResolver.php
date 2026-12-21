<?php

namespace App\Services\Cards;

use App\Data\Cards\CardId;
use App\Services\Dashboard\DashboardFilters;
use Illuminate\Contracts\Container\Container;
use InvalidArgumentException;

/**
 * Each card's figures by id, under the page's filters. The cards go to their
 * families' adapters (CardAdapters), each called once with all of its cards,
 * so cards that share a service read it once.
 */
final class CardResolver
{
    public function __construct(private readonly Container $container) {}

    /**
     * @param  list<CardId>  $cards  available cards only
     * @return array<string, mixed> each card's figures, keyed by id, in the order given
     *
     * @throws InvalidArgumentException for a card whose family isn't built
     */
    public function resolve(array $cards, DashboardFilters $filters): array
    {
        $byFamily = [];

        foreach ($cards as $card) {
            $family = CardAdapters::for($card)
                ?? throw new InvalidArgumentException("No adapter draws the card {$card->value}.");
            $byFamily[$family][] = $card;
        }

        $figures = [];

        foreach ($byFamily as $family => $familyCards) {
            /** @var CardAdapter $adapter */
            $adapter = $this->container->make($family);
            $figures += $adapter->resolve($familyCards, $filters);
        }

        $ordered = [];

        foreach ($cards as $card) {
            $ordered[$card->value] = $figures[$card->value];
        }

        return $ordered;
    }
}
