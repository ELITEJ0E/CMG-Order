<?php

declare(strict_types=1);

namespace Genie\TenantGenerator\Core\Archetype;

use Genie\TenantGenerator\Core\Format\GenieIds;
use Genie\TenantGenerator\Core\Resources;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

/**
 * A Tenant's business parameters (plan.md, "Archetype"), loaded strictly: an unknown key, a missing key or a
 * value out of range fails with the file and the key's path. Money is held in minor units (sen).
 */
final class Archetype
{
    /**
     * Where Outlets given as a count are placed. The Archetype format has no key for it yet: each such Archetype trades
     * in the Klang Valley. Outlets listed by name have their own addresses.
     */
    public const AREAS = 'klang-valley';

    public const WEEKDAYS = ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'];

    /** The kinds of restaurant an Archetype can be (business.restaurant_type). */
    public const RESTAURANT_TYPES = ['kopitiam', 'cafe', 'bubble_tea', 'family_restaurant', 'mamak'];

    /** The channels an order can come through (business.channel_mix). */
    public const CHANNELS = ['pos', 'mini_program', 'app', 'qr', 'kiosk', ...self::DELIVERY_PLATFORMS];

    /** The channels that only deliver. Their orders name no customer, as none of EIOS's does. */
    public const DELIVERY_PLATFORMS = ['grabfood', 'shopeefood', 'foodpanda'];

    /** The ways an order can be taken (business.order_type_mix). */
    public const ORDER_TYPES = ['dine_in', 'takeaway', 'delivery'];

    /** The ways an order can be paid (business.payment_mix). */
    public const PAYMENT_METHODS = ['card', 'ewallet', 'cash'];

    /** How far the listed Outlets' volumes may average from 1: each is written to two decimals. */
    private const VOLUME_TOLERANCE = 0.01;

    /** An Outlet's ref has three digits (ot-001), and the files' orders are sorted by it as text. */
    private const MAX_NAMED_OUTLETS = 999;

    /** A trading day is at most this long: closes equal to opens means open around the clock. */
    private const DAY_MINUTES = 24 * 60;

    /**
     * @param  list<NamedOutlet>  $namedOutlets  empty when outlets is a count
     * @param  array<string, float>  $channelMix  of all orders
     * @param  array<string, array<string, float>>  $channelMixes  order type → its own mix
     * @param  array<string, float>  $orderTypeMix
     * @param  array<string, float>  $paymentMix  of all orders
     * @param  array<string, array<string, float>>  $paymentMixes  order type → its own mix
     * @param  list<string>  $serviceChargeOrderTypes
     * @param  list<Peak>  $peaks
     * @param  array<string, float>  $weekdayWeights  mon … sun
     * @param  array<string, int>  $categories  category name → item count, in the file's order
     */
    private function __construct(
        private readonly string $name,
        private readonly string $sha256,
        private readonly string $brandName,
        private readonly string $restaurantType,
        private readonly string $currency,
        private readonly string $timezone,
        private readonly int $outlets,
        private readonly array $namedOutlets,
        private readonly int $monthlyRevenuePerOutlet,
        private readonly int $averageTicket,
        private readonly array $channelMix,
        private readonly array $channelMixes,
        private readonly array $orderTypeMix,
        private readonly array $paymentMix,
        private readonly array $paymentMixes,
        private readonly float $voidRate,
        private readonly int $customerCount,
        private readonly float $customerOrderShare,
        private readonly int $serviceChargePercent,
        private readonly array $serviceChargeOrderTypes,
        private readonly int $taxPercent,
        private readonly int $opensMinute,
        private readonly int $closesMinute,
        private readonly array $peaks,
        private readonly float $base,
        private readonly array $weekdayWeights,
        private readonly Catalogue $catalogue,
        private readonly Areas $areas,
        private readonly int $menuItems,
        private readonly array $categories,
        private readonly float $zipfS,
    ) {}

    /** @return list<string> the names of every bundled Archetype, sorted */
    public static function available(): array
    {
        return Resources::names('archetypes');
    }

    /** A bundled Archetype: core/resources/archetypes/{name}.yaml. */
    public static function named(string $name): self
    {
        $path = Resources::path('archetypes', $name);
        if (! is_file($path)) {
            throw new InvalidArchetype("Unknown Archetype '{$name}' (known: ".implode(', ', Resources::names('archetypes')).')');
        }
        $archetype = self::fromFile($path);
        if ($archetype->name !== $name) {
            throw new InvalidArchetype("{$name}.yaml: archetype must be '{$name}', its file name (got '{$archetype->name}')");
        }

        return $archetype;
    }

    public static function fromFile(string $path): self
    {
        $source = basename($path);
        $bytes = is_file($path) ? file_get_contents($path) : false;
        if ($bytes === false) {
            throw new InvalidArchetype("No Archetype file at {$path}");
        }
        try {
            $data = Yaml::parse($bytes);
        } catch (ParseException $e) {
            throw new InvalidArchetype("{$source}: not valid YAML: {$e->getMessage()}", previous: $e);
        }

        $root = Node::root($data, $source)->only(['archetype', 'business', 'customers', 'charges', 'trading', 'menu']);
        $name = $root->string('archetype', '/^[a-z0-9][a-z0-9-]*$/', 'lower-case letters, digits and hyphens');

        $business = $root->map('business')->only([
            'brand_name', 'restaurant_type', 'currency', 'timezone', 'outlets', 'monthly_revenue_per_outlet',
            'average_ticket', 'channel_mix', 'order_type_mix', 'payment_mix', 'void_rate',
        ]);
        $restaurantType = $business->string('restaurant_type');
        if (! in_array($restaurantType, self::RESTAURANT_TYPES, true)) {
            $business->fail('must be one of '.implode(', ', self::RESTAURANT_TYPES)." (got '{$restaurantType}')", 'restaurant_type');
        }
        $currency = $business->string('currency');
        if ($currency !== 'MYR') {
            $business->fail("must be MYR (got '{$currency}'): cash rounding follows Malaysia's 5-sen rule", 'currency');
        }
        $timezone = $business->string('timezone');
        if (! in_array($timezone, \DateTimeZone::listIdentifiers(), true)) {
            $business->fail("must be an IANA time zone (got '{$timezone}')", 'timezone');
        }
        $areas = Areas::named(self::AREAS);
        $namedOutlets = $business->isList('outlets') ? self::readNamedOutlets($business) : [];
        $outlets = $namedOutlets === [] ? $business->int('outlets', 1, $areas->count()) : count($namedOutlets);
        $orderTypeMix = $business->mix('order_type_mix', self::ORDER_TYPES);
        $anyOrderType = array_values(array_diff(self::CHANNELS, self::DELIVERY_PLATFORMS));
        [$channelMix, $channelMixes] = self::readMixes($business, 'channel_mix', $orderTypeMix, $anyOrderType, self::DELIVERY_PLATFORMS);
        [$paymentMix, $paymentMixes] = self::readMixes($business, 'payment_mix', $orderTypeMix, self::PAYMENT_METHODS);

        $customers = $root->map('customers')->only(['count', 'order_share']);

        $charges = $root->map('charges')->only(['service_charge', 'tax']);
        $serviceCharge = $charges->map('service_charge')->only(['percent', 'order_types']);
        $serviceChargeOrderTypes = $serviceCharge->listOfStrings('order_types');
        foreach ($serviceChargeOrderTypes as $orderType) {
            if (! isset($orderTypeMix[$orderType])) {
                $serviceCharge->fail("names '{$orderType}', which business.order_type_mix does not have", 'order_types');
            }
        }

        $trading = $root->map('trading')->only(['hours', 'peaks', 'base', 'weekday_weights']);
        $hours = $trading->map('hours')->only(['opens', 'closes']);
        // Minutes after the trading day's midnight: a time earlier than opening is on the next calendar day.
        $opens = $hours->timeOfDay('opens');
        $closes = $hours->timeOfDay('closes');
        if ($closes <= $opens) {
            $closes += self::DAY_MINUTES;
        }
        $peaks = [];
        foreach ($trading->listOfMaps('peaks') as $peak) {
            $peak->only(['at', 'spread_minutes', 'weight']);
            $at = $peak->timeOfDay('at');
            if ($at < $opens) {
                $at += self::DAY_MINUTES;
            }
            if ($at >= $closes) {
                $peak->fail('is outside trading hours '.$hours->string('opens').'–'.$hours->string('closes'), 'at');
            }
            $peaks[] = new Peak(
                atMinute: $at,
                spreadMinutes: $peak->number('spread_minutes', 0.0, exclusiveMin: true),
                weight: $peak->number('weight', 0.0),
            );
        }
        $base = $trading->number('base', 0.0);
        if ($base === 0.0 && array_sum(array_map(static fn (Peak $p): float => $p->weight, $peaks)) === 0.0) {
            $trading->fail('needs a base or a peak above zero, or no orders can be placed');
        }
        $weekdays = $trading->map('weekday_weights')->only(self::WEEKDAYS);
        $weekdayWeights = [];
        foreach (self::WEEKDAYS as $day) {
            $weekdayWeights[$day] = $weekdays->number($day, 0.0);
        }
        if (array_sum($weekdayWeights) === 0.0) {
            $weekdays->fail('must have at least one day above zero');
        }

        $menu = $root->map('menu')->only(['catalogue', 'items', 'categories', 'popularity']);
        $catalogue = Catalogue::named($menu->string('catalogue'));
        if ($catalogue->currency() !== $currency) {
            $menu->fail("catalogue {$catalogue->name()} is priced in {$catalogue->currency()}, not {$currency}", 'catalogue');
        }
        $menuItems = $menu->int('items', 1);
        $categoryNode = $menu->map('categories');
        $categories = [];
        foreach ($categoryNode->keys() as $category) {
            $count = $categoryNode->int($category, 1);
            if (! $catalogue->has($category)) {
                $categoryNode->fail("is not a category of catalogue {$catalogue->name()} (it has: ".implode(', ', $catalogue->categories()).')', $category);
            }
            $available = count($catalogue->items($category));
            if ($count > $available) {
                $categoryNode->fail("asks for {$count} items, but catalogue {$catalogue->name()} has only {$available}", $category);
            }
            $categories[$category] = $count;
        }
        if (array_sum($categories) !== $menuItems) {
            $menu->fail('categories add up to '.array_sum($categories)." items, not the {$menuItems} that items asks for");
        }

        return new self(
            name: $name,
            sha256: hash('sha256', $bytes),
            brandName: $business->string('brand_name'),
            restaurantType: $restaurantType,
            currency: $currency,
            timezone: $timezone,
            outlets: $outlets,
            namedOutlets: $namedOutlets,
            monthlyRevenuePerOutlet: $business->money('monthly_revenue_per_outlet'),
            averageTicket: $business->money('average_ticket'),
            channelMix: $channelMix,
            channelMixes: $channelMixes,
            orderTypeMix: $orderTypeMix,
            paymentMix: $paymentMix,
            paymentMixes: $paymentMixes,
            voidRate: $business->number('void_rate', 0.0, 1.0, exclusiveMax: true),
            customerCount: $customers->int('count', 1),
            customerOrderShare: $customers->number('order_share', 0.0, 1.0),
            serviceChargePercent: $serviceCharge->int('percent', 0, 100),
            serviceChargeOrderTypes: $serviceChargeOrderTypes,
            taxPercent: $charges->map('tax')->only(['percent'])->int('percent', 0, 100),
            opensMinute: $opens,
            closesMinute: $closes,
            peaks: $peaks,
            base: $base,
            weekdayWeights: $weekdayWeights,
            catalogue: $catalogue,
            areas: $areas,
            menuItems: $menuItems,
            categories: $categories,
            zipfS: $menu->map('popularity')->only(['zipf_s'])->number('zipf_s', 0.0),
        );
    }

    /**
     * business.channel_mix or payment_mix: one mix for every order type, or one for each of order_type_mix's, told apart
     * by its keys. The mix of all orders is the file's own when it has one, untouched, else each order type's weighed
     * by its share.
     *
     * @param  array<string, float>  $orderTypeMix
     * @param  list<string>  $allowed  the names a mix may have
     * @param  list<string>  $deliveryOnly  the names that only delivery's own mix may have as well
     * @return array{array<string, float>, array<string, array<string, float>>} of all orders, and by order type
     */
    private static function readMixes(Node $business, string $key, array $orderTypeMix, array $allowed, array $deliveryOnly = []): array
    {
        $node = $business->map($key);
        if (array_intersect($node->keys(), self::ORDER_TYPES) === []) {
            $mix = $business->mix($key, $allowed);

            return [$mix, array_map(static fn (): array => $mix, $orderTypeMix)];
        }

        $node->only(array_keys($orderTypeMix));
        $all = [];
        $mixes = [];
        foreach ($orderTypeMix as $orderType => $orderTypeShare) {
            $mixes[$orderType] = $node->mix($orderType, $orderType === 'delivery' ? [...$allowed, ...$deliveryOnly] : $allowed);
            foreach ($mixes[$orderType] as $name => $share) {
                $all[$name] = ($all[$name] ?? 0.0) + $orderTypeShare * $share;
            }
        }

        return [$all, $mixes];
    }

    /**
     * business.outlets as a list. Names are compared by the outlet ID the apps give them, so a clash fails here rather
     * than in each reader of the files. The volumes must average 1, which keeps monthly_revenue_per_outlet the mean; they
     * are not scaled to it, so one store's volume changes no other store's orders.
     *
     * @return non-empty-list<NamedOutlet>
     */
    private static function readNamedOutlets(Node $business): array
    {
        $outlets = [];
        $codes = [];
        $ids = [];
        foreach ($business->listOfMaps('outlets') as $entry) {
            $entry->only(['code', 'name', 'store_type', 'city', 'state', 'postcode', 'volume']);
            $outlet = new NamedOutlet(
                code: $entry->string('code'),
                name: $entry->string('name', '/^\S(?:.*\S)?$/D', 'one line with no space around it'),
                storeType: $entry->string('store_type'),
                city: $entry->string('city'),
                state: $entry->string('state'),
                postcode: $entry->string('postcode', '/^\d{5}$/D', 'five digits, quoted'),
                volume: $entry->number('volume', 0.0, exclusiveMin: true),
            );
            try {
                $id = GenieIds::outletId($outlet->name);
            } catch (\InvalidArgumentException $e) {
                $entry->fail("can't be used: {$e->getMessage()}", 'name');
            }
            if (isset($ids[$id])) {
                $entry->fail("gives the outlet ID {$id}, which an earlier outlet has (got '{$outlet->name}')", 'name');
            }
            if (isset($codes[$outlet->code])) {
                $entry->fail("is used twice (got '{$outlet->code}')", 'code');
            }
            $ids[$id] = true;
            $codes[$outlet->code] = true;
            $outlets[] = $outlet;
        }
        if ($outlets === []) {
            $business->fail('must name at least one outlet', 'outlets');
        }
        if (count($outlets) > self::MAX_NAMED_OUTLETS) {
            $business->fail('must name at most '.self::MAX_NAMED_OUTLETS.' outlets (got '.count($outlets).')', 'outlets');
        }
        $mean = array_sum(array_map(static fn (NamedOutlet $outlet): float => $outlet->volume, $outlets)) / count($outlets);
        if (abs($mean - 1.0) > self::VOLUME_TOLERANCE) {
            $business->fail('volumes must average 1 (got '.round($mean, 4).')', 'outlets');
        }

        return $outlets;
    }

    public function name(): string
    {
        return $this->name;
    }

    /** SHA-256 of the YAML file's bytes, as the manifest records it. */
    public function sha256(): string
    {
        return $this->sha256;
    }

    public function brandName(): string
    {
        return $this->brandName;
    }

    /** One of RESTAURANT_TYPES. */
    public function restaurantType(): string
    {
        return $this->restaurantType;
    }

    public function currency(): string
    {
        return $this->currency;
    }

    public function timezone(): string
    {
        return $this->timezone;
    }

    /** How many Outlets, whether business.outlets is a count or a list. */
    public function outlets(): int
    {
        return $this->outlets;
    }

    /** @return list<NamedOutlet> business.outlets as a list, in the file's order; empty when it is a count */
    public function namedOutlets(): array
    {
        return $this->namedOutlets;
    }

    /** Collected, in sen. */
    public function monthlyRevenuePerOutlet(): int
    {
        return $this->monthlyRevenuePerOutlet;
    }

    /** Collected, in sen. */
    public function averageTicket(): int
    {
        return $this->averageTicket;
    }

    /** @return array<string, float> each channel's share of all orders, in the order the file first names them: keys from CHANNELS */
    public function channelMix(): array
    {
        return $this->channelMix;
    }

    /** @return array<string, float> each channel's share of one order type's orders, in the file's order */
    public function channelMixOf(string $orderType): array
    {
        return $this->channelMixes[$orderType] ?? throw new \LogicException("{$this->name} has no '{$orderType}' orders");
    }

    /** @return array<string, float> keys from ORDER_TYPES */
    public function orderTypeMix(): array
    {
        return $this->orderTypeMix;
    }

    /** @return array<string, float> each method's share of all orders, in the order the file first names them: keys from PAYMENT_METHODS */
    public function paymentMix(): array
    {
        return $this->paymentMix;
    }

    /** @return array<string, float> each method's share of one order type's orders, in the file's order */
    public function paymentMixOf(string $orderType): array
    {
        return $this->paymentMixes[$orderType] ?? throw new \LogicException("{$this->name} has no '{$orderType}' orders");
    }

    public function voidRate(): float
    {
        return $this->voidRate;
    }

    /** How many customers the Tenant has, across its Outlets. */
    public function customerCount(): int
    {
        return $this->customerCount;
    }

    /** The share of completed orders that carry a customer_ref, from 0 to 1, of those not on a delivery platform. */
    public function customerOrderShare(): float
    {
        return $this->customerOrderShare;
    }

    /** The same orders' share of all completed ones, the delivery platforms' included. */
    public function customerShareOfAllOrders(): float
    {
        $platforms = array_sum(array_intersect_key($this->channelMix, array_flip(self::DELIVERY_PLATFORMS)));

        return $this->customerOrderShare * (1 - $platforms);
    }

    public function serviceChargePercent(): int
    {
        return $this->serviceChargePercent;
    }

    /** @return list<string> */
    public function serviceChargeOrderTypes(): array
    {
        return $this->serviceChargeOrderTypes;
    }

    /** Charged on net + service charge. */
    public function taxPercent(): int
    {
        return $this->taxPercent;
    }

    /** Minutes after the trading day's midnight, below 24 h. */
    public function opensMinute(): int
    {
        return $this->opensMinute;
    }

    /**
     * Minutes after the trading day's midnight: later than opensMinute() and at most opensMinute() + 1440. Past
     * 1440 when trading ends after midnight; opensMinute() + 1440 when it never closes. A clock time is this % 1440.
     */
    public function closesMinute(): int
    {
        return $this->closesMinute;
    }

    /** @return list<Peak> */
    public function peaks(): array
    {
        return $this->peaks;
    }

    public function base(): float
    {
        return $this->base;
    }

    /** @return array<string, float> mon … sun */
    public function weekdayWeights(): array
    {
        return $this->weekdayWeights;
    }

    public function catalogue(): Catalogue
    {
        return $this->catalogue;
    }

    public function areas(): Areas
    {
        return $this->areas;
    }

    public function menuItems(): int
    {
        return $this->menuItems;
    }

    /** @return array<string, int> category name → item count, in the file's order */
    public function categories(): array
    {
        return $this->categories;
    }

    public function zipfS(): float
    {
        return $this->zipfS;
    }
}
