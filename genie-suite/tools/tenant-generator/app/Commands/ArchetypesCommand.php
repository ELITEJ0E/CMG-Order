<?php

declare(strict_types=1);

namespace App\Commands;

use Genie\TenantGenerator\Core\Archetype\Archetype;
use Genie\TenantGenerator\Core\Generation\OrderTimes;
use LaravelZero\Framework\Commands\Command;

/**
 * Every bundled Archetype side by side: one column each, one row per business parameter, with the numbers the
 * generator derives from them (orders a day, the shape of the day) so they can be compared at a glance. Values are
 * kept short (mixes in whole percents, categories one per line) so five Archetypes fit a 200-column terminal.
 */
class ArchetypesCommand extends Command
{
    protected $signature = 'archetypes';

    protected $description = 'Show every bundled Archetype side by side';

    private const BARS = ['▁', '▂', '▃', '▄', '▅', '▆', '▇', '█'];

    public function handle(): int
    {
        $archetypes = array_map(Archetype::named(...), Archetype::available());

        if ($archetypes === []) {
            $this->components->warn('No Archetypes are bundled.');

            return self::SUCCESS;
        }

        $this->table(
            ['', ...array_map(static fn (Archetype $a): string => $a->name(), $archetypes)],
            array_map(
                static fn (string $label, \Closure $value): array => [$label, ...array_map($value, $archetypes)],
                array_keys(self::rows()),
                self::rows(),
            ),
        );
        $this->line('  Trading hours: a closing time earlier than or equal to the opening time is on the next day (equal: open 24 hours).');
        $this->line('  Day shape: order intensity per hour from opening, each Archetype scaled to its own busiest hour.');

        return self::SUCCESS;
    }

    /** @return array<string, \Closure(Archetype): string> */
    private static function rows(): array
    {
        return [
            'Restaurant type' => static fn (Archetype $a): string => $a->restaurantType(),
            'Brand' => static fn (Archetype $a): string => $a->brandName(),
            'Outlets' => static fn (Archetype $a): string => (string) $a->outlets(),
            'Revenue / outlet / month' => static fn (Archetype $a): string => self::money($a, $a->monthlyRevenuePerOutlet(), 0),
            'Average ticket' => static fn (Archetype $a): string => self::money($a, $a->averageTicket(), 2),
            'Orders / outlet / day' => static fn (Archetype $a): string => sprintf('~%d', round(self::ordersPerDay($a))),
            'Trading hours' => static fn (Archetype $a): string => self::clock($a->opensMinute()).'–'.self::clock($a->closesMinute()),
            'Peaks' => static fn (Archetype $a): string => implode(' ', array_map(
                static fn ($peak): string => self::clock($peak->atMinute),
                $a->peaks(),
            )),
            'Day shape' => static fn (Archetype $a): string => self::dayShape($a),
            'Busiest day' => static fn (Archetype $a): string => implode(', ', array_map(
                ucfirst(...),
                array_keys($a->weekdayWeights(), max($a->weekdayWeights()), true),
            )),
            'Order types %' => static fn (Archetype $a): string => self::mix($a->orderTypeMix()),
            'Channels %' => static fn (Archetype $a): string => self::mix($a->channelMix()),
            'Payments %' => static fn (Archetype $a): string => self::mix($a->paymentMix()),
            'Service charge' => static fn (Archetype $a): string => $a->serviceChargePercent() === 0
                ? 'none'
                : sprintf('%d%% %s', $a->serviceChargePercent(), str_replace('_', '-', implode(', ', $a->serviceChargeOrderTypes()))),
            'Tax' => static fn (Archetype $a): string => $a->taxPercent().'%',
            'Void rate' => static fn (Archetype $a): string => self::percent($a->voidRate()),
            'Customers' => static fn (Archetype $a): string => sprintf('%s · %s of orders', number_format($a->customerCount()), self::percent($a->customerShareOfAllOrders())),
            'Catalogue' => static fn (Archetype $a): string => $a->catalogue()->name(),
            'Menu items' => static fn (Archetype $a): string => (string) $a->menuItems(),
            'Categories' => static fn (Archetype $a): string => implode("\n", array_map(
                static fn (string $category, int $count): string => "{$category} {$count}",
                array_keys($a->categories()),
                $a->categories(),
            )),
            'Bestseller skew (Zipf s)' => static fn (Archetype $a): string => (string) $a->zipfS(),
            'Timezone' => static fn (Archetype $a): string => $a->timezone(),
        ];
    }

    /** The mean the generator draws each day's count from, averaged over the week. */
    private static function ordersPerDay(Archetype $a): float
    {
        return $a->monthlyRevenuePerOutlet() * 12 / 365 / $a->averageTicket() / (1 - $a->voidRate());
    }

    /**
     * One bar per trading hour, from opening (up to 24 bars when trading runs around the clock): the intensity the
     * generator draws each order's minute by (OrderTimes::intensity), averaged over the hour.
     */
    private static function dayShape(Archetype $a): string
    {
        $hours = [];
        for ($start = $a->opensMinute(); $start < $a->closesMinute(); $start += 60) {
            $sum = 0.0;
            $end = min($start + 60, $a->closesMinute());
            for ($minute = $start; $minute < $end; $minute++) {
                $sum += OrderTimes::intensity($a, $minute);
            }
            $hours[] = $sum / ($end - $start);
        }
        $max = max($hours);

        return implode('', array_map(
            static fn (float $h): string => self::BARS[(int) min(7, floor($h / $max * 8))],
            $hours,
        ));
    }

    /** @param array<string, float> $mix */
    private static function mix(array $mix): string
    {
        arsort($mix);

        return implode(' · ', array_map(
            static fn (string $key, float $share): string => str_replace('_', '-', $key).' '.rtrim(self::percent($share), '%'),
            array_keys($mix),
            $mix,
        ));
    }

    private static function money(Archetype $a, int $sen, int $decimals): string
    {
        return $a->currency().' '.number_format($sen / 100, $decimals);
    }

    private static function percent(float $share): string
    {
        return rtrim(rtrim(number_format($share * 100, 1), '0'), '.').'%';
    }

    /** A clock time: minutes past the trading day's midnight, modulo 24 h. */
    private static function clock(int $minute): string
    {
        $minute %= 24 * 60;

        return sprintf('%02d:%02d', intdiv($minute, 60), $minute % 60);
    }
}
