<?php

declare(strict_types=1);

namespace Genie\TenantGenerator\Core\Generation;

use Genie\TenantGenerator\Core\Archetype\Archetype;
use Genie\TenantGenerator\Core\Archetype\NamedOutlet;

/**
 * The Tenant's Outlets, ot-001 upwards, each from its own "outlet:{ref}" stream: an area not yet taken by an
 * earlier Outlet, an opening date, a street address and a phone. Outlets the Archetype lists by name draw no area: the
 * list, in its order, gives their name, code and town.
 * Nothing depends on the period, so the same seed gives the same Outlets for any anchor date or length.
 */
final class Outlets
{
    /** Outlets open between these dates; a period may not start before the latest opening. */
    public const OPENED_FROM = '2015-01-01';

    public const OPENED_TO = '2022-12-31';

    /** @return list<array<string, mixed>> as outlets.jsonl lines */
    public static function generate(Archetype $archetype, RandomStreams $streams): array
    {
        $named = $archetype->namedOutlets();
        $free = $archetype->areas()->all();
        $outlets = [];

        for ($n = 1; $n <= $archetype->outlets(); $n++) {
            $ref = sprintf('ot-%03d', $n);
            $faker = $streams->stream("outlet:{$ref}");

            if ($named !== []) {
                $place = $named[$n - 1];
                $name = $place->name;
                $country = NamedOutlet::COUNTRY;
            } else {
                $pick = $faker->numberBetween(0, count($free) - 1);
                $place = $free[$pick];
                array_splice($free, $pick, 1);
                $name = "{$archetype->brandName()} {$place->name}";
                $country = $place->country;
            }
            $openedOn = Draw::date($faker, self::OPENED_FROM, self::OPENED_TO);
            $line1 = $faker->streetAddress();
            $phone = $faker->numerify('+603%#######');

            $outlets[] = [
                'outlet_ref' => $ref,
                'code' => $place->code,
                'name' => $name,
                'timezone' => $archetype->timezone(),
                'currency' => $archetype->currency(),
                'opened_on' => $openedOn,
                'address' => [
                    'line1' => $line1,
                    'city' => $place->city,
                    'state' => $place->state,
                    'postcode' => $place->postcode,
                    'country' => $country,
                ],
                'phone' => $phone,
                'trading_hours' => [[
                    'days' => Archetype::WEEKDAYS,
                    'opens' => self::clock($archetype->opensMinute()),
                    'closes' => self::clock($archetype->closesMinute() % 1440),   // earlier or equal: the next day
                ]],
            ];
        }

        return $outlets;
    }

    /** An Outlet's orders against the mean Outlet's, by its place in generate()'s list: 1 for each when outlets is a count. */
    public static function volume(Archetype $archetype, int $index): float
    {
        $named = $archetype->namedOutlets();

        return $named === [] ? 1.0 : $named[$index]->volume;
    }

    private static function clock(int $minute): string
    {
        return sprintf('%02d:%02d', intdiv($minute, 60), $minute % 60);
    }
}
