<?php

declare(strict_types=1);

use Genie\TenantGenerator\Core\Archetype\Archetype;
use Genie\TenantGenerator\Core\Generation\Channels;
use Genie\TenantGenerator\Core\Generation\RandomStreams;

/** @return list<array<string, mixed>> orders.jsonl lines without their channel */
function withoutChannels(string $directory): array
{
    return array_map(static function (array $order): array {
        unset($order['channel']);

        return $order;
    }, jsonl("{$directory}/orders.jsonl"));
}

it('draws channels from a stream of their own, so the mix changes no other byte of any file', function (): void {
    $mixed = generateTenant(42, '2026-11-30', 7);
    $posOnly = generateTenant(42, '2026-11-30', 7, Archetype::fromFile(posOnlyKopitiam()));

    foreach (['outlets.jsonl', 'menu_items.jsonl', 'customers.jsonl', 'expected.json'] as $file) {
        expect(file_get_contents("{$mixed}/{$file}"))->toBe(file_get_contents("{$posOnly}/{$file}"));
    }
    $channels = array_count_values(array_column(jsonl("{$mixed}/orders.jsonl"), 'channel'));
    expect(withoutChannels($mixed))->toBe(withoutChannels($posOnly))
        ->and(array_unique(array_column(jsonl("{$posOnly}/orders.jsonl"), 'channel')))->toBe(['pos'])
        ->and(array_keys($channels))->toEqualCanonicalizing(['pos', 'mini_program', 'app']);
});

it('draws each channel at its share of a large sample, voided orders too', function (): void {
    $orders = array_fill(0, 20_000, ['status' => 'completed', 'order_type' => 'dine_in', 'channel' => null]);
    $assigned = (new Channels(Archetype::named('kopitiam')))->assign($orders, (new RandomStreams(42))->stream('channels:test'));
    $counts = array_count_values(array_column($assigned, 'channel'));

    expect($counts['pos'] / 20_000)->toBeGreaterThan(0.84)->toBeLessThan(0.86)
        ->and($counts['mini_program'] / 20_000)->toBeGreaterThan(0.09)->toBeLessThan(0.11)
        ->and($counts['app'] / 20_000)->toBeGreaterThan(0.04)->toBeLessThan(0.06);

    $voided = array_filter(jsonl(generateTenant(42, '2026-11-30', 28).'/orders.jsonl'), static fn (array $order): bool => $order['status'] === 'voided');
    expect(array_unique(array_column($voided, 'channel')))->toContain('mini_program');
});

it('draws nothing for a mix with one channel above 0, so its Tenant is the pos-only one', function (): void {
    $zeroApp = Archetype::fromFile(editedArchetype('channel_mix: { pos: 0.85, mini_program: 0.10, app: 0.05 }', 'channel_mix: { pos: 1.0, app: 0.0 }'));
    $streams = new RandomStreams(42);
    $faker = $streams->stream('channels:test');
    $assigned = (new Channels($zeroApp))->assign(array_fill(0, 50, ['order_type' => 'dine_in', 'channel' => null]), $faker);
    $next = $faker->randomFloat(9, 0, 1);

    expect(array_unique(array_column($assigned, 'channel')))->toBe(['pos'])
        ->and($next)->toBe($streams->stream('channels:test')->randomFloat(9, 0, 1));

    $zeroAppTenant = generateTenant(42, '2026-11-30', 3, $zeroApp);
    $posOnlyTenant = generateTenant(42, '2026-11-30', 3, Archetype::fromFile(posOnlyKopitiam()));
    foreach (['outlets.jsonl', 'menu_items.jsonl', 'customers.jsonl', 'orders.jsonl', 'expected.json'] as $file) {
        expect(file_get_contents("{$zeroAppTenant}/{$file}"))->toBe(file_get_contents("{$posOnlyTenant}/{$file}"));
    }
});

it('draws each order type\'s channels at their shares, and a delivery platform only for delivery', function (): void {
    $archetype = Archetype::fromFile(deliveryKopitiam());
    $orders = [];
    for ($i = 0; $i < 20_000; $i++) {
        foreach (Archetype::ORDER_TYPES as $orderType) {
            $orders[] = ['order_type' => $orderType, 'channel' => null];
        }
    }
    $counts = [];
    foreach ((new Channels($archetype))->assign($orders, (new RandomStreams(42))->stream('channels:test')) as $i => $order) {
        expect($order['order_type'])->toBe($orders[$i]['order_type']);
        $counts[$order['order_type']][$order['channel']] = ($counts[$order['order_type']][$order['channel']] ?? 0) + 1;
    }

    foreach (Archetype::ORDER_TYPES as $orderType) {
        $mix = $archetype->channelMixOf($orderType);
        expect(array_keys($counts[$orderType]))->toEqualCanonicalizing(array_keys($mix));
        foreach ($mix as $channel => $share) {
            expect($counts[$orderType][$channel] / 20_000)->toEqualWithDelta($share, 0.01, "{$orderType} by {$channel}");
        }
    }
});

it('draws nothing for an order type with one channel, so the others\' draws are as without it', function (): void {
    $channels = new Channels(Archetype::fromFile(deliveryKopitiam()));
    $streams = new RandomStreams(42);
    $row = static fn (string $orderType): array => ['order_type' => $orderType, 'channel' => null];
    $dineIn = $channels->assign(array_fill(0, 200, $row('dine_in')), $streams->stream('channels:test'));
    $mixed = $channels->assign(array_merge(...array_fill(0, 200, [$row('takeaway'), $row('dine_in')])), $streams->stream('channels:test'));

    expect(array_values(array_filter($mixed, static fn (array $order): bool => $order['order_type'] === 'dine_in')))->toBe($dineIn);
});

it('gives the same files for a mix written once or for each order type', function (): void {
    $mix = '{ pos: 0.85, mini_program: 0.10, app: 0.05 }';
    $flat = generateTenant(42, '2026-11-30', 7);
    $byOrderType = generateTenant(42, '2026-11-30', 7, Archetype::fromFile(editedArchetype("channel_mix: {$mix}", "channel_mix: { dine_in: {$mix}, takeaway: {$mix} }")));

    foreach (['outlets.jsonl', 'menu_items.jsonl', 'customers.jsonl', 'orders.jsonl', 'expected.json'] as $file) {
        expect(file_get_contents("{$byOrderType}/{$file}"))->toBe(file_get_contents("{$flat}/{$file}"));
    }
});
