<?php

declare(strict_types=1);

namespace Genie\TenantGenerator\Core\Generation;

use Faker\Generator as Faker;
use Genie\TenantGenerator\Core\Archetype\Archetype;

/**
 * An order's lines: a number of item draws with mean 1 + λ, each with quantity 1, 2 or 3 (weights 82 / 15 / 3). An
 * item drawn twice becomes one line with the quantities added, which leaves the expected ticket unchanged.
 *
 * λ is solved once per generation so that the expected collected ticket equals the Archetype's average_ticket,
 * ignoring rounding: E[collected] = (1 + λ) × E[quantity] × E[price] × (1 + service charge share) × (1 + tax).
 */
final readonly class Basket
{
    public const QUANTITY_WEIGHTS = [1 => 82, 2 => 15, 3 => 3];

    private function __construct(public float $lambda) {}

    public static function solve(Archetype $archetype, Menu $menu): self
    {
        $meanQuantity = 0.0;
        foreach (self::QUANTITY_WEIGHTS as $quantity => $weight) {
            $meanQuantity += $quantity * $weight;
        }
        $meanQuantity /= array_sum(self::QUANTITY_WEIGHTS);

        $serviceChargeShare = 0.0;
        foreach ($archetype->serviceChargeOrderTypes() as $orderType) {
            $serviceChargeShare += $archetype->orderTypeMix()[$orderType];
        }
        $charges = (1 + $archetype->serviceChargePercent() / 100 * $serviceChargeShare) * (1 + $archetype->taxPercent() / 100);

        $oneLine = $meanQuantity * $menu->weightedMeanPrice() * $charges;
        $lambda = $archetype->averageTicket() / $oneLine - 1;
        if ($lambda < 0) {
            throw new GenerationFailed(sprintf(
                'Archetype %s: average_ticket %.2f is below the expected ticket of a one-line basket on this menu (%.2f)',
                $archetype->name(),
                $archetype->averageTicket() / 100,
                $oneLine / 100,
            ));
        }

        return new self($lambda);
    }

    /**
     * The draws are uniform in 1..n, with mean (n + 1) / 2. n is 2λ + 1 rounded down, or up with probability its
     * fraction, so the mean is 1 + λ exactly.
     *
     * @return list<array{item: MenuItem, quantity: int}> in the order first drawn
     */
    public function draw(Faker $faker, Menu $menu): array
    {
        $span = 2 * $this->lambda + 1;
        $most = (int) floor($span);
        if (Draw::chance($faker, $span - $most)) {
            $most++;
        }

        $lines = [];
        $draws = $faker->numberBetween(1, $most);
        for ($i = 0; $i < $draws; $i++) {
            $item = $menu->draw($faker);
            $quantity = Draw::weighted($faker, self::QUANTITY_WEIGHTS);
            if (isset($lines[$item->ref])) {
                $lines[$item->ref]['quantity'] += $quantity;
            } else {
                $lines[$item->ref] = ['item' => $item, 'quantity' => $quantity];
            }
        }

        return array_values($lines);
    }
}
