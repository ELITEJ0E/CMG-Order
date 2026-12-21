<?php

declare(strict_types=1);

namespace Genie\TenantGenerator\Core\Generation;

use Faker\Generator as Faker;

/**
 * The few draws Faker has no single call for, each built on Faker's own.
 *
 * @internal
 */
final class Draw
{
    /** randomFloat rounds to this many decimals (its default draws a random number of them). */
    private const DECIMALS = 9;

    /** True with probability $probability. */
    public static function chance(Faker $faker, float $probability): bool
    {
        return $faker->randomFloat(self::DECIMALS, 0, 1) < $probability;
    }

    /**
     * One key of $weights, with probability proportional to its weight.
     *
     * @template K of array-key
     *
     * @param  non-empty-array<K, float|int>  $weights
     * @return K
     */
    public static function weighted(Faker $faker, array $weights): int|string
    {
        $target = $faker->randomFloat(self::DECIMALS, 0, 1) * array_sum($weights);
        $cumulative = 0.0;
        $last = null;
        foreach ($weights as $key => $weight) {
            if ($weight <= 0) {
                continue;
            }
            $cumulative += $weight;
            $last = $key;
            if ($target < $cumulative) {
                return $key;
            }
        }

        return $last ?? throw new \LogicException('No weight is above zero');
    }

    /**
     * An index of $weights, each between 0 and 1, with probability proportional to its weight: Faker's
     * biasedNumberBetween, whose x in [0, 1] stands for index floor(x · n). Its x can be exactly 1, so n is clamped.
     *
     * @param  non-empty-list<float>  $weights
     */
    public static function biased(Faker $faker, array $weights): int
    {
        $count = count($weights);
        $index = $faker->biasedNumberBetween(0, $count - 1, static fn (float $x): float => $weights[min((int) ($x * $count), $count - 1)]);

        return min($index, $count - 1);
    }

    /** A date from $from to $to (Y-m-d, both included), by Faker's dateTimeBetween over absolute UTC times. */
    public static function date(Faker $faker, string $from, string $to): string
    {
        return $faker->dateTimeBetween(new \DateTime("{$from}T00:00:00Z"), new \DateTime("{$to}T23:59:59Z"), 'UTC')->format('Y-m-d');
    }
}
