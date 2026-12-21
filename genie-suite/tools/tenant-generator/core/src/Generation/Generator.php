<?php

declare(strict_types=1);

namespace Genie\TenantGenerator\Core\Generation;

use Genie\TenantGenerator\Core\Format\ExpectedTotals;
use Genie\TenantGenerator\Core\Format\Manifest;
use Genie\TenantGenerator\Core\Format\Writer;

/**
 * Generates a Demo Tenant into a directory: outlets, menu, customers, then each Outlet's orders one business day at
 * a time (never all orders in memory), each day's orders given their channels, then its completed ones customers, each
 * from a stream of its own, expected.json and the manifest. Each stream is drawn to its end before the next is seeded
 * (RandomStreams). The same request always gives the same bytes.
 */
final class Generator
{
    public const NAME = 'tenant-generator';

    public const VERSION = '0.2.0';

    public function generate(GenerationRequest $request, string $directory): Manifest
    {
        $archetype = $request->archetype;
        $streams = new RandomStreams($request->randomSeed);

        if ($request->periodFrom <= Customers::JOINED_TO) {
            throw new GenerationFailed("The period starts on {$request->periodFrom}, but customers join up to ".Customers::JOINED_TO.': start it on '
                .(new \DateTimeImmutable(Customers::JOINED_TO.'T00:00:00Z'))->modify('+1 day')->format('Y-m-d').' or later');
        }

        $menu = Menu::generate($archetype, $streams->stream('menu'));
        $outlets = Outlets::generate($archetype, $streams);
        foreach ($outlets as $outlet) {
            if ($outlet['opened_on'] > $request->periodFrom) {
                throw new GenerationFailed("The period starts on {$request->periodFrom}, before {$outlet['outlet_ref']} opened on {$outlet['opened_on']}");
            }
        }
        $customers = Customers::generate($archetype, $streams, min(array_column($outlets, 'opened_on')));
        $dayOrders = new DayOrders($archetype, $menu, Basket::solve($archetype, $menu), new OrderTimes($archetype));
        $channels = new Channels($archetype);
        $dates = $request->dates();
        $expected = new ExpectedTotals(array_column($outlets, 'outlet_ref'), $dates, $archetype->currency());

        $writer = Writer::create($directory);
        foreach ($outlets as $outlet) {
            $writer->outlet($outlet);
        }
        foreach ($menu->items() as $item) {
            $writer->menuItem($item->toArray($archetype->currency()));
        }
        foreach ($customers->rows() as $customer) {
            $writer->customer($customer);
        }
        foreach ($outlets as $index => $outlet) {
            $volume = Outlets::volume($archetype, $index);
            $timezone = new \DateTimeZone($outlet['timezone']);
            foreach ($dates as $date) {
                $orders = $dayOrders->generate($outlet['outlet_ref'], $timezone, $date, $streams->stream("orders:{$outlet['outlet_ref']}:{$date}"), $volume);
                // Channels first: whether an order can name a customer depends on its channel.
                $orders = $channels->assign($orders, $streams->stream("channels:{$outlet['outlet_ref']}:{$date}"));
                foreach ($customers->assign($orders, $streams->stream("customers:{$outlet['outlet_ref']}:{$date}")) as $order) {
                    $writer->order($order);
                    $expected->add($order);
                }
            }
        }

        return $writer->finish([
            'generator' => ['name' => self::NAME, 'version' => self::VERSION],
            'archetype' => ['name' => $archetype->name(), 'sha256' => $archetype->sha256()],
            'random_seed' => $request->randomSeed,
            'anchor_date' => $request->anchorDate,
            'period' => ['from' => $request->periodFrom, 'to' => $request->anchorDate, 'days' => $request->days],
            'tenant' => [
                'tenant_ref' => $archetype->name(),
                'brand_name' => $archetype->brandName(),
                'restaurant_type' => $archetype->restaurantType(),
                'currency' => $archetype->currency(),
                'timezone' => $archetype->timezone(),
            ],
        ], $expected->document());
    }
}
