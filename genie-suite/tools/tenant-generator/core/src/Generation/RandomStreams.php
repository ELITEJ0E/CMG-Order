<?php

declare(strict_types=1);

namespace Genie\TenantGenerator\Core\Generation;

use Faker\Factory;
use Faker\Generator as Faker;

/**
 * One random stream per key, each a pure function of (random_seed, key). The keys are "menu", "outlet:{outlet_ref}",
 * "customer:{customer_ref}", "customers" (who orders often), "orders:{outlet_ref}:{Y-m-d}" and
 * "customers:{outlet_ref}:{Y-m-d}" (which orders carry a customer) and "channels:{outlet_ref}:{Y-m-d}" (which channel
 * each order came through), so adding a day, an Outlet or a customer changes no other stream.
 *
 * Every draw is Faker's. Faker seeds PHP's one global Mersenne Twister, so only one stream exists at a time: stream()
 * reseeds it, and the caller draws everything that stream gives before the next call. Nothing interleaves two streams.
 */
final class RandomStreams
{
    private readonly Faker $faker;

    public function __construct(private readonly int $randomSeed)
    {
        $this->faker = Factory::create('ms_MY');
    }

    /** The one Faker, seeded from the first 32 bits of sha256("{random_seed}|{key}"). */
    public function stream(string $key): Faker
    {
        $this->faker->seed(unpack('N', hash('sha256', "{$this->randomSeed}|{$key}", true))[1]);

        return $this->faker;
    }
}
