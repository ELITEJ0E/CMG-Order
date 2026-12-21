<?php

declare(strict_types=1);

namespace Genie\TenantGenerator\Core\Generation;

use Faker\Generator as Faker;
use Genie\TenantGenerator\Core\Archetype\Archetype;
use Genie\TenantGenerator\Core\Format\Schema;

/**
 * The Tenant's customers, cus-0001 upwards, each from its own "customer:{ref}" stream: a joining date, then from Faker
 * a name, a Malaysian mobile number and an email, each unique across customers, and a date of birth. Nothing depends
 * on the period, so the same seed gives the same customers for any anchor date or length.
 *
 * assign() gives a share of an outlet-day's completed orders a customer, but none to a delivery platform's, from that
 * outlet-day's own stream, so every other field of every order is the same as without customers.
 */
final class Customers
{
    /** Customers join up to this date, so a period must start after it. */
    public const JOINED_TO = '2024-12-31';

    /** Customers are born between these dates. */
    public const BORN_FROM = '1960-01-01';

    public const BORN_TO = '2008-12-31';

    /**
     * How unevenly orders spread over customers: in a shuffle of the customers drawn once per generation, the weight
     * falls by a factor e every DECAY of the list. At 0.3 the top tenth place about 30% of the customer orders and
     * the busiest about 3.5 times the mean, so regulars order a few times a week, not every day. Fixed here, not an
     * Archetype key.
     */
    public const DECAY = 0.3;

    /** A customer orders at most once per outlet-day: a repeat is redrawn this many times, then left a Walk-in. */
    public const REDRAWS = 5;

    /**
     * @param  list<array<string, string>>  $rows  as customers.jsonl lines, in customer_ref order
     * @param  non-empty-list<string>  $byRank  customer_refs, most frequent first
     * @param  non-empty-list<float>  $weights  each rank's weight: 1 for the first
     */
    private function __construct(
        private readonly array $rows,
        private readonly array $byRank,
        private readonly array $weights,
        private readonly float $orderShare,
    ) {}

    /** @param string $joinedFrom Y-m-d, the earliest Outlet's opening: customers join between it and JOINED_TO */
    public static function generate(Archetype $archetype, RandomStreams $streams, string $joinedFrom): self
    {
        if ($joinedFrom > self::JOINED_TO) {
            throw new GenerationFailed("Customers join from the first Outlet's opening up to ".self::JOINED_TO.", but it opened on {$joinedFrom}");
        }
        $width = max(4, strlen((string) $archetype->customerCount()));

        $rows = [];
        for ($n = 1; $n <= $archetype->customerCount(); $n++) {
            $ref = sprintf("cus-%0{$width}d", $n);
            $faker = $streams->stream("customer:{$ref}");
            $joinedOn = Draw::date($faker, $joinedFrom, self::JOINED_TO);
            $rows[] = [
                'customer_ref' => $ref,
                'name' => $faker->name(),
                // A clash redraws from the same stream, so the result is still fixed by the seed.
                'phone' => '+'.$faker->unique()->mobileNumber(true, false),   // "60" + the number without its trunk 0: E.164
                'email' => $faker->unique()->safeEmail(),
                'date_of_birth' => Draw::date($faker, self::BORN_FROM, self::BORN_TO),
                'joined_on' => $joinedOn,
            ];
        }

        $byRank = $streams->stream('customers')->shuffleArray(array_column($rows, 'customer_ref'));
        $weights = [];
        foreach (array_keys($byRank) as $rank) {
            $weights[] = exp(-$rank / (self::DECAY * count($byRank)));
        }

        return new self($rows, $byRank, $weights, $archetype->customerOrderShare());
    }

    /** @return list<array<string, string>> as customers.jsonl lines, in customer_ref order */
    public function rows(): array
    {
        return $this->rows;
    }

    /**
     * The orders with a customer_ref on each completed order that draws one (probability order_share), in order
     * sequence from $faker. Voided orders and a delivery platform's keep null and draw nothing.
     *
     * @param  list<array<string, mixed>>  $orders  orders.jsonl lines of one outlet-day, in placed_at order, each with its channel
     * @return list<array<string, mixed>>
     */
    public function assign(array $orders, Faker $faker): array
    {
        $today = [];
        foreach ($orders as $i => $order) {
            if ($order['status'] !== Schema::STATUS_COMPLETED || in_array($order['channel'], Archetype::DELIVERY_PLATFORMS, true)) {
                continue;
            }
            if (! Draw::chance($faker, $this->orderShare)) {
                continue;
            }
            for ($draw = 0; $draw <= self::REDRAWS; $draw++) {
                $ref = $this->byRank[Draw::biased($faker, $this->weights)];
                if (! isset($today[$ref])) {
                    $today[$ref] = true;
                    $orders[$i]['customer_ref'] = $ref;

                    break;
                }
            }
        }

        return $orders;
    }
}
