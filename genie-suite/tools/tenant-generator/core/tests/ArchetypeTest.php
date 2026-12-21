<?php

declare(strict_types=1);

use Genie\TenantGenerator\Core\Archetype\Archetype;
use Genie\TenantGenerator\Core\Archetype\InvalidArchetype;
use Genie\TenantGenerator\Core\Archetype\NamedOutlet;

it('loads kopitiam, with money in sen', function (): void {
    $archetype = Archetype::named('kopitiam');

    expect($archetype->name())->toBe('kopitiam')
        ->and($archetype->restaurantType())->toBe('kopitiam')
        ->and($archetype->timezone())->toBe('Asia/Kuala_Lumpur')
        ->and($archetype->sha256())->toBe(hash_file('sha256', dirname(__DIR__).'/resources/archetypes/kopitiam.yaml'))
        ->and($archetype->averageTicket())->toBe(4200)
        ->and($archetype->monthlyRevenuePerOutlet())->toBe(18_000_000)
        ->and($archetype->categories())->toBe(['Mains' => 8, 'Sides' => 4, 'Drinks' => 6, 'Desserts' => 2])
        ->and($archetype->channelMix())->toBe(['pos' => 0.85, 'mini_program' => 0.10, 'app' => 0.05])
        ->and($archetype->orderTypeMix())->toBe(['dine_in' => 0.65, 'takeaway' => 0.35])
        ->and($archetype->customerCount())->toBe(400)
        ->and($archetype->customerOrderShare())->toBe(0.30);
});

it('loads an Archetype from a path', function (): void {
    expect(Archetype::fromFile(editedArchetype('brand_name: Kopi Lane', 'brand_name: Kopi Lorong'))->brandName())->toBe('Kopi Lorong');
});

it('rejects an unknown Archetype name', function (): void {
    expect(fn () => Archetype::named('no-such-place'))
        ->toThrow(InvalidArchetype::class, "Unknown Archetype 'no-such-place' (known: bubble-tea, cafe, family-restaurant, hungry-house, kopitiam, kopitiam-chain, mamak)");
});

it('rejects what it cannot use, naming the key', function (string $search, string $replace, string $message): void {
    expect(fn () => Archetype::fromFile(editedArchetype($search, $replace)))->toThrow(InvalidArchetype::class, $message);
})->with([
    'an unknown key' => ['  void_rate: 0.02', "  void_rate: 0.02\n  loyalty_rate: 0.1", 'business.loyalty_rate is an unknown key'],
    'an unknown top-level key' => ['menu:', "loyalty: 3\nmenu:", 'loyalty is an unknown key'],
    'a mix that does not sum to 1' => ['dine_in: 0.65', 'dine_in: 0.60', 'business.order_type_mix must sum to 1 (got 0.95)'],
    'an unknown channel' => ['app: 0.05', 'beep: 0.05', 'business.channel_mix.beep is an unknown key'],
    'a delivery platform in a mix for every order type' => ['app: 0.05', 'grabfood: 0.05', 'business.channel_mix.grabfood is an unknown key'],
    'an unknown order type' => ['takeaway: 0.35', 'drive_thru: 0.35', 'business.order_type_mix.drive_thru is an unknown key'],
    'a channel mix that does not sum to 1' => ['mini_program: 0.10', 'mini_program: 0.20', 'business.channel_mix must sum to 1 (got 1.1)'],
    'a category count the catalogue cannot fill' => ['Desserts: 2', 'Desserts: 12', 'menu.categories.Desserts asks for 12 items, but catalogue malaysian-kopitiam has only 6'],
    'categories that miss the item count' => ['items: 20', 'items: 21', 'categories add up to 20 items, not the 21 that items asks for'],
    'a category the catalogue lacks' => ['Desserts: 2', 'Desserts: 1, Noodles: 1', 'menu.categories.Noodles is not a category of catalogue malaysian-kopitiam'],
    'a fractional percent' => ['tax: { percent: 6 }', 'tax: { percent: 6.5 }', 'charges.tax.percent must be a whole number (got 6.5)'],
    'a missing key' => ['  void_rate: 0.02', '', 'business.void_rate is missing'],
    'a service charge on an unknown order type' => ['order_types: [dine_in]', 'order_types: [delivery]', "names 'delivery', which business.order_type_mix does not have"],
    'an unknown time zone' => ['timezone: Asia/Kuala_Lumpur', 'timezone: Asia/Klang', 'must be an IANA time zone'],
    'a missing restaurant_type' => ["  restaurant_type: kopitiam\n", '', 'business.restaurant_type is missing'],
    'an unknown restaurant_type' => ['restaurant_type: kopitiam', 'restaurant_type: hawker', "business.restaurant_type must be one of kopitiam, cafe, bubble_tea, family_restaurant, mamak (got 'hawker')"],
    'a badly formed closing time' => ['closes: "22:00"', 'closes: "24:00"', 'trading.hours.closes must be a time "HH:MM"'],
    'a missing closing time' => [', closes: "22:00"', '', 'trading.hours.closes is missing'],
    'a peak after closing' => ['at: "19:30"', 'at: "23:00"', 'trading.peaks[2].at is outside trading hours 08:00–22:00'],
    'a peak before opening, so the next day, after closing' => ['at: "08:45"', 'at: "07:30"', 'trading.peaks[0].at is outside trading hours 08:00–22:00'],
    'more outlets than areas' => ['outlets: 1', 'outlets: 99', 'business.outlets must be between 1 and 26'],
    'sub-sen money' => ['average_ticket: 42.00', 'average_ticket: 42.005', 'must have at most two decimals'],
    'another currency' => ['currency: MYR', 'currency: SGD', 'must be MYR'],
    'a missing customers block' => ["customers:\n  count: 400                           # how many customers the Tenant has, across its outlets\n  order_share: 0.30                    # the share of completed orders that carry a customer_ref\n", '', 'customers is missing'],
    'an order_share above 1' => ['order_share: 0.30', 'order_share: 1.2', 'customers.order_share must be at most 1 (got 1.2)'],
    'no customers' => ['count: 400', 'count: 0', 'customers.count must be at least 1 (got 0)'],
    'an unknown customers key' => ['order_share: 0.30', "order_share: 0.30\n  churn: 0.1", 'customers.churn is an unknown key'],
    'an unknown catalogue' => ['catalogue: malaysian-kopitiam', 'catalogue: italian-trattoria', "Unknown catalogue 'italian-trattoria'"],
]);

it('loads a channel mix that is the same for each order type', function (): void {
    $archetype = Archetype::named('kopitiam');

    expect($archetype->channelMixOf('dine_in'))->toBe(['pos' => 0.85, 'mini_program' => 0.10, 'app' => 0.05])
        ->and($archetype->channelMixOf('takeaway'))->toBe($archetype->channelMixOf('dine_in'))
        ->and(fn () => $archetype->channelMixOf('delivery'))->toThrow(LogicException::class, "kopitiam has no 'delivery' orders");
});

it('loads a channel mix by order type, and weighs it into one for all orders', function (): void {
    $archetype = Archetype::fromFile(deliveryKopitiam());

    expect($archetype->orderTypeMix())->toBe(['dine_in' => 0.50, 'takeaway' => 0.20, 'delivery' => 0.30])
        ->and($archetype->channelMixOf('dine_in'))->toBe(['pos' => 0.70, 'qr' => 0.20, 'kiosk' => 0.10])
        ->and($archetype->channelMixOf('takeaway'))->toBe(['pos' => 1.0])
        ->and($archetype->channelMixOf('delivery'))->toBe(['grabfood' => 0.50, 'shopeefood' => 0.30, 'foodpanda' => 0.20])
        ->and($archetype->channelMix())->toEqualWithDelta(
            ['pos' => 0.55, 'qr' => 0.10, 'kiosk' => 0.05, 'grabfood' => 0.15, 'shopeefood' => 0.09, 'foodpanda' => 0.06],
            1e-9,
        );
});

it('loads a payment mix that is the same for each order type, or one for each', function (): void {
    $flat = Archetype::named('kopitiam');
    $byOrderType = Archetype::fromFile(deliveryKopitiam(ewalletDeliveries()));

    expect($flat->paymentMix())->toBe(['card' => 0.45, 'ewallet' => 0.35, 'cash' => 0.20])
        ->and($flat->paymentMixOf('takeaway'))->toBe($flat->paymentMix())
        ->and(fn () => $flat->paymentMixOf('delivery'))->toThrow(LogicException::class, "kopitiam has no 'delivery' orders")
        ->and($byOrderType->paymentMixOf('dine_in'))->toBe(['card' => 0.45, 'ewallet' => 0.35, 'cash' => 0.20])
        ->and($byOrderType->paymentMixOf('delivery'))->toBe(['ewallet' => 1.0])
        ->and($byOrderType->paymentMix())->toEqualWithDelta(['card' => 0.315, 'ewallet' => 0.545, 'cash' => 0.14], 1e-9);
});

it('counts the orders that can carry a customer: all but the delivery platforms\'', function (): void {
    expect(Archetype::named('kopitiam')->customerShareOfAllOrders())->toBe(0.30)
        ->and(Archetype::fromFile(deliveryKopitiam())->customerShareOfAllOrders())->toEqualWithDelta(0.30 * 0.70, 1e-9);
});

it('rejects a mix by order type that it cannot use, naming the key', function (string $search, string $replace, string $message): void {
    $path = deliveryKopitiam();
    $yaml = file_get_contents($path);
    expect(substr_count($yaml, $search))->toBe(1);
    file_put_contents($path, str_replace($search, $replace, $yaml));

    expect(fn () => Archetype::fromFile($path))->toThrow(InvalidArchetype::class, $message);
})->with([
    'a delivery platform on dine-in' => ['kiosk: 0.10', 'grabfood: 0.10', 'business.channel_mix.dine_in.grabfood is an unknown key'],
    'a delivery platform on takeaway' => ['takeaway: { pos: 1.0 }', 'takeaway: { foodpanda: 1.0 }', 'business.channel_mix.takeaway.foodpanda is an unknown key'],
    'an order type without a mix' => ['takeaway: { pos: 1.0 }, ', '', 'business.channel_mix.takeaway is missing'],
    'a mix for an order type it does not have' => ['takeaway: 0.20, delivery: 0.30', 'takeaway: 0.50', 'business.channel_mix.delivery is an unknown key'],
    'one that does not sum to 1' => ['kiosk: 0.10', 'kiosk: 0.20', 'business.channel_mix.dine_in must sum to 1 (got 1.1)'],
    'an empty one' => ['takeaway: { pos: 1.0 }', 'takeaway: {}', 'business.channel_mix.takeaway must name at least one of: pos'],
    'a channel beside the order types' => ['takeaway: { pos: 1.0 }', 'takeaway: { pos: 1.0 }, pos: 1.0', 'business.channel_mix.pos is an unknown key'],
    'an order type without a payment mix' => ['payment_mix: { card: 0.45, ewallet: 0.35, cash: 0.20 }', 'payment_mix: { dine_in: { cash: 1.0 }, delivery: { ewallet: 1.0 } }', 'business.payment_mix.takeaway is missing'],
    'a payment mix for an order type it does not have' => ['payment_mix: { card: 0.45, ewallet: 0.35, cash: 0.20 }', 'payment_mix: { dine_in: { cash: 1.0 }, takeaway: { cash: 1.0 }, delivery: { ewallet: 1.0 }, drive_thru: { cash: 1.0 } }', 'business.payment_mix.drive_thru is an unknown key'],
    'a payment method it does not know' => ['payment_mix: { card: 0.45, ewallet: 0.35, cash: 0.20 }', 'payment_mix: { dine_in: { cash: 1.0 }, takeaway: { cash: 1.0 }, delivery: { grabpay: 1.0 } }', 'business.payment_mix.delivery.grabpay is an unknown key'],
    'a delivery platform as a payment method' => ['payment_mix: { card: 0.45, ewallet: 0.35, cash: 0.20 }', 'payment_mix: { dine_in: { cash: 1.0 }, takeaway: { cash: 1.0 }, delivery: { grabfood: 1.0 } }', 'business.payment_mix.delivery.grabfood is an unknown key'],
    'a payment mix by order type that does not sum to 1' => ['payment_mix: { card: 0.45, ewallet: 0.35, cash: 0.20 }', 'payment_mix: { dine_in: { cash: 0.9 }, takeaway: { cash: 1.0 }, delivery: { ewallet: 1.0 } }', 'business.payment_mix.dine_in must sum to 1 (got 0.9)'],
    'a payment method beside the order types' => ['payment_mix: { card: 0.45, ewallet: 0.35, cash: 0.20 }', 'payment_mix: { dine_in: { cash: 1.0 }, takeaway: { cash: 1.0 }, delivery: { ewallet: 1.0 }, cash: 1.0 }', 'business.payment_mix.cash is an unknown key'],
    'a share where a mix belongs' => ['takeaway: { pos: 1.0 }', 'takeaway: 1.0', 'business.channel_mix.takeaway must be a mapping'],
]);

it('loads a list of named outlets, in the file\'s order', function (): void {
    $archetype = Archetype::fromFile(namedOutletsKopitiam(threeOutlets()));

    expect($archetype->outlets())->toBe(3)
        ->and($archetype->namedOutlets())->toEqual([
            new NamedOutlet('140001', 'Suria KLCC', 'Premium Flagship', 'Kuala Lumpur', 'Kuala Lumpur', '50088', 1.2),
            new NamedOutlet('140002', 'Gurney Plaza', 'Mall Inline', 'George Town', 'Penang', '10250', 0.6),
            new NamedOutlet('140003', 'KLIA Terminal 1', 'Airport Terminal', 'Sepang', 'Selangor', '64000', 1.2),
        ]);
});

it('has no named outlets when outlets is a count', function (): void {
    expect(Archetype::named('kopitiam-chain')->outlets())->toBe(25)
        ->and(Archetype::named('kopitiam-chain')->namedOutlets())->toBe([]);
});

it('takes more named outlets than there are areas', function (): void {
    $outlets = array_map(
        static fn (int $n): string => "{ code: \"{$n}\", name: Store {$n}, store_type: Shoplot, city: Ipoh, state: Perak, postcode: \"30000\", volume: 1 }",
        range(1, 30),
    );

    expect(Archetype::fromFile(namedOutletsKopitiam($outlets))->outlets())->toBe(30);
});

it('refuses more named outlets than a three-digit ref can number', function (): void {
    $outlets = array_map(
        static fn (int $n): string => "{ code: \"{$n}\", name: Store {$n}, store_type: Shoplot, city: Ipoh, state: Perak, postcode: \"30000\", volume: 1 }",
        range(1, 1000),
    );

    expect(fn () => Archetype::fromFile(namedOutletsKopitiam($outlets)))
        ->toThrow(InvalidArchetype::class, 'business.outlets must name at most 999 outlets (got 1000)');
});

it('refuses an empty list of outlets', function (): void {
    expect(fn () => Archetype::fromFile(namedOutletsKopitiam([])))
        ->toThrow(InvalidArchetype::class, 'business.outlets must name at least one outlet');
});

it('refuses a named outlet it cannot use, naming the key', function (string $search, string $replace, string $message): void {
    $outlets = str_replace($search, $replace, threeOutlets(), $count);
    expect($count)->toBe(1)
        ->and(fn () => Archetype::fromFile(namedOutletsKopitiam($outlets)))->toThrow(InvalidArchetype::class, $message);
})->with([
    'an unknown key' => ['name: Gurney Plaza', 'name: Gurney Plaza, region: North', 'business.outlets[1].region is an unknown key'],
    'a missing volume' => [', volume: 0.6', '', 'business.outlets[1].volume is missing'],
    'a missing store type' => [' store_type: Mall Inline,', '', 'business.outlets[1].store_type is missing'],
    'a volume of 0' => ['volume: 0.6', 'volume: 0', 'business.outlets[1].volume must be more than 0 (got 0)'],
    'volumes that do not average 1' => ['volume: 0.6', 'volume: 0.7', 'business.outlets volumes must average 1 (got 1.0333)'],
    'two names with one outlet ID' => ['name: Gurney Plaza', 'name: "Suria  Klcc"', 'business.outlets[1].name gives the outlet ID SURIA-KLCC, which an earlier outlet has'],
    'two equal codes' => ['code: "140002"', 'code: "140001"', "business.outlets[1].code is used twice (got '140001')"],
    'a name that is not ASCII' => ['name: Gurney Plaza', 'name: Café Gurney', "business.outlets[1].name can't be used: Outlet name 'Café Gurney' is not printable ASCII"],
    'a name with a space before it' => ['name: Gurney Plaza', 'name: " Gurney Plaza"', 'business.outlets[1].name must be one line with no space around it'],
    'a postcode with a line break after it' => ['postcode: "10250"', 'postcode: "10250\n"', 'business.outlets[1].postcode must be five digits, quoted'],
    'a postcode of four digits' => ['postcode: "10250"', 'postcode: "1025"', 'business.outlets[1].postcode must be five digits, quoted'],
    'a postcode without quotes' => ['postcode: "10250"', 'postcode: 10250', 'business.outlets[1].postcode must be a non-empty string'],
]);

it('reads a closing time earlier than opening as the next day', function (): void {
    $archetype = Archetype::fromFile(editedArchetype('closes: "22:00"', 'closes: "02:00"'));

    expect($archetype->opensMinute())->toBe(8 * 60)
        ->and($archetype->closesMinute())->toBe(26 * 60);
});

it('reads a closing time equal to opening as open 24 hours', function (): void {
    $archetype = Archetype::fromFile(editedArchetype('closes: "22:00"', 'closes: "08:00"'));

    expect($archetype->closesMinute())->toBe($archetype->opensMinute() + 24 * 60);
});

it('puts a peak earlier than opening on the next calendar day', function (): void {
    $archetype = Archetype::fromFile(editedArchetype(['closes: "22:00"' => 'closes: "02:00"', 'at: "19:30"' => 'at: "00:30"']));

    expect(array_map(static fn ($peak): int => $peak->atMinute, $archetype->peaks()))
        ->toBe([8 * 60 + 45, 12 * 60 + 45, 24 * 60 + 30]);
});

// hungry-house is extracted from a real company's data (data-pipeline/scripts/hh_eios_archetype.py), so it takes the
// company's name rather than its restaurant type's.
it('loads every bundled Archetype, each named after its restaurant type, alone or with a variant (kopitiam-chain), or after its company (hungry-house)', function (string $name): void {
    $archetype = Archetype::named($name);
    $type = str_replace('_', '-', $archetype->restaurantType());
    $company = in_array($name, ['hungry-house'], true);

    expect($company || $name === $type || str_starts_with($name, "{$type}-"))->toBeTrue("{$name} isn't named after {$type}")
        ->and(Archetype::RESTAURANT_TYPES)->toContain($archetype->restaurantType());
})->with(Archetype::available());
