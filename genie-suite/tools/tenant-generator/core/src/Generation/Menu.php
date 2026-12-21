<?php

declare(strict_types=1);

namespace Genie\TenantGenerator\Core\Generation;

use Faker\Generator as Faker;
use Genie\TenantGenerator\Core\Archetype\Archetype;
use Genie\TenantGenerator\Core\Archetype\Catalogue;

/**
 * The Tenant's menu, drawn from the "menu" stream: per category (in the Archetype's order) the asked-for number
 * of catalogue items, each priced in sen within its band and rounded to 10 sen; then a popularity rank shuffled
 * once, which gives each item its Zipf weight 1 / rank^s, the bias of Faker's draw in draw().
 */
final class Menu
{
    /** @var non-empty-list<MenuItem> by popularity rank, most popular first */
    private readonly array $byRank;

    /** @var non-empty-list<float> the Zipf weight of each rank: 1 for the first */
    private readonly array $rankWeights;

    private readonly float $totalWeight;

    /** @param list<MenuItem> $items in menu order */
    private function __construct(private readonly array $items)
    {
        $byRank = $items;
        usort($byRank, static fn (MenuItem $a, MenuItem $b): int => $a->rank <=> $b->rank);
        $this->byRank = $byRank;
        $this->rankWeights = array_map(static fn (MenuItem $item): float => $item->weight, $byRank);
        $this->totalWeight = array_sum(array_map(static fn (MenuItem $item): float => $item->weight, $items));
    }

    public static function generate(Archetype $archetype, Faker $faker): self
    {
        $chosen = [];
        foreach ($archetype->categories() as $category => $count) {
            $candidates = $archetype->catalogue()->items($category);
            $keys = $faker->randomElements(array_keys($candidates), $count);
            sort($keys);   // catalogue order
            foreach ($keys as $key) {
                $item = $candidates[$key];
                $chosen[] = [
                    'item' => $item,
                    'category' => $category,
                    'price' => intdiv($faker->numberBetween($item->priceMin, $item->priceMax) + 5, 10) * 10,
                ];
            }
        }

        $ranks = $faker->shuffleArray(range(1, count($chosen)));
        $items = [];
        foreach ($chosen as $i => $entry) {
            $items[] = new MenuItem(
                ref: $entry['item']->ref,
                name: $entry['item']->name,
                categoryRef: 'cat-'.Catalogue::slug($entry['category']),
                categoryName: $entry['category'],
                price: $entry['price'],
                rank: $ranks[$i],
                weight: $ranks[$i] ** -$archetype->zipfS(),
            );
        }

        return new self($items);
    }

    /** @return list<MenuItem> in menu order */
    public function items(): array
    {
        return $this->items;
    }

    /** One item, drawn by its Zipf weight. */
    public function draw(Faker $faker): MenuItem
    {
        return $this->byRank[Draw::biased($faker, $this->rankWeights)];
    }

    /** The mean price of one drawn item, in sen: Σ weight × price / Σ weight. */
    public function weightedMeanPrice(): float
    {
        $sum = 0.0;
        foreach ($this->items as $item) {
            $sum += $item->weight * $item->price;
        }

        return $sum / $this->totalWeight;
    }
}
