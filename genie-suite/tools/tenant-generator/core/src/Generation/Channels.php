<?php

declare(strict_types=1);

namespace Genie\TenantGenerator\Core\Generation;

use Faker\Generator as Faker;
use Genie\TenantGenerator\Core\Archetype\Archetype;

/**
 * Which channel each order came through, from the Archetype's channel_mix for its order type: one weighted draw per
 * order, completed and voided, in order sequence, from the outlet-day's own "channels:{outlet_ref}:{date}" stream. An
 * order type with one channel above 0 draws nothing. A mix changes no other field of any order, but that a delivery
 * platform's order names no customer (Customers::assign).
 *
 * @internal
 */
final class Channels
{
    /** @var array<string, non-empty-array<string, float>> order type → its channels above 0, in the file's order */
    private readonly array $mixes;

    public function __construct(Archetype $archetype)
    {
        $mixes = [];
        foreach (array_keys($archetype->orderTypeMix()) as $orderType) {
            $mixes[$orderType] = array_filter($archetype->channelMixOf($orderType), static fn (float $share): bool => $share > 0);
            if ($mixes[$orderType] === []) {
                throw new \LogicException('A channel mix sums to 1, so it has a channel above 0');
            }
        }
        $this->mixes = $mixes;
    }

    /**
     * The orders, each with its channel.
     *
     * @param  list<array<string, mixed>>  $orders  orders.jsonl lines of one outlet-day, in placed_at order, each with its order_type
     * @return list<array<string, mixed>>
     */
    public function assign(array $orders, Faker $faker): array
    {
        foreach ($orders as $i => $order) {
            $mix = $this->mixes[$order['order_type']];
            $orders[$i]['channel'] = count($mix) === 1 ? array_key_first($mix) : Draw::weighted($faker, $mix);
        }

        return $orders;
    }
}
