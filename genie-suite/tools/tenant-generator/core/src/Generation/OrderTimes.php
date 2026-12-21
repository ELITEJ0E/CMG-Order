<?php

declare(strict_types=1);

namespace Genie\TenantGenerator\Core\Generation;

use Faker\Generator as Faker;
use Genie\TenantGenerator\Core\Archetype\Archetype;

/**
 * When in the trading day orders are placed: a minute drawn by the intensity base + Σ weight · exp(−(t − at)² / 2·spread²)
 * (Faker's biasedNumberBetween), then a uniform second in it. Times count from the trading day's midnight, so trading
 * past midnight gives times of 24 h and more.
 */
final class OrderTimes
{
    /** @var non-empty-list<float> each trading minute's intensity, from opening, scaled so the busiest is 1 */
    private readonly array $weights;

    private readonly int $opensMinute;

    public function __construct(Archetype $archetype)
    {
        $this->opensMinute = $archetype->opensMinute();
        $intensity = [];
        for ($minute = $archetype->opensMinute(); $minute < $archetype->closesMinute(); $minute++) {
            $intensity[] = self::intensity($archetype, $minute);
        }
        $max = max($intensity);
        if ($max <= 0.0) {
            throw new GenerationFailed("Archetype {$archetype->name()}: no orders can be placed inside its trading hours");
        }
        $this->weights = array_map(static fn (float $value): float => $value / $max, $intensity);
    }

    /** The intensity at $minute after the trading day's midnight. The CLI's day shape draws it too. */
    public static function intensity(Archetype $archetype, int $minute): float
    {
        $value = $archetype->base();
        foreach ($archetype->peaks() as $peak) {
            $z = ($minute - $peak->atMinute) / $peak->spreadMinutes;
            $value += $peak->weight * exp(-0.5 * $z * $z);
        }

        return $value;
    }

    /** Seconds after the trading day's midnight, within trading hours: below 48 h. */
    public function draw(Faker $faker): int
    {
        return ($this->opensMinute + Draw::biased($faker, $this->weights)) * 60 + $faker->numberBetween(0, 59);
    }
}
