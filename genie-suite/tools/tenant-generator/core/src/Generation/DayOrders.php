<?php

declare(strict_types=1);

namespace Genie\TenantGenerator\Core\Generation;

use Faker\Generator as Faker;
use Genie\TenantGenerator\Core\Archetype\Archetype;
use Genie\TenantGenerator\Core\Format\Schema;

/**
 * One Outlet's orders for one business day, from that day's own stream: a count within ±10% of the day's mean, times
 * drawn and sorted, then per order (in time order) its order type, basket, void, payment method and completion time.
 * The business day is the trading day: an order placed after midnight, in hours that run past it, keeps the date
 * trading began.
 */
final class DayOrders
{
    /** A day's count is uniform within this share either side of its mean: plausible, not a Poisson draw. */
    private const COUNT_SPREAD = 0.10;

    /** Seconds from placed to completed, per order type: a delivery is complete when it arrives. */
    private const COMPLETION = ['dine_in' => [20 * 60, 55 * 60], 'takeaway' => [5 * 60, 15 * 60], 'delivery' => [20 * 60, 45 * 60]];

    private readonly float $ordersPerDay;

    private readonly float $meanWeekdayWeight;

    public function __construct(
        private readonly Archetype $archetype,
        private readonly Menu $menu,
        private readonly Basket $basket,
        private readonly OrderTimes $times,
    ) {
        // Voided orders earn nothing, so the day's count is raised to leave the revenue target to the completed ones.
        $this->ordersPerDay = $archetype->monthlyRevenuePerOutlet() * 12 / 365 / $archetype->averageTicket() / (1 - $archetype->voidRate());
        $this->meanWeekdayWeight = array_sum($archetype->weekdayWeights()) / count($archetype->weekdayWeights());
    }

    /** The day's mean number of orders, voided ones included, at an Outlet of this volume (Outlets::volume). */
    public function mean(string $date, float $volume = 1.0): float
    {
        $weekday = Archetype::WEEKDAYS[(int) (new \DateTimeImmutable($date.'T00:00:00Z'))->format('N') - 1];

        return $this->ordersPerDay * $this->archetype->weekdayWeights()[$weekday] / $this->meanWeekdayWeight * $volume;
    }

    /** @return list<array<string, mixed>> orders.jsonl lines, in placed_at order */
    public function generate(string $outletRef, \DateTimeZone $timezone, string $date, Faker $faker, float $volume = 1.0): array
    {
        $mean = $this->mean($date, $volume);
        $count = $faker->numberBetween((int) round($mean * (1 - self::COUNT_SPREAD)), (int) round($mean * (1 + self::COUNT_SPREAD)));
        $seconds = [];
        for ($i = 0; $i < $count; $i++) {
            $seconds[] = $this->times->draw($faker);
        }
        sort($seconds);

        $orders = [];
        foreach ($seconds as $i => $second) {
            $orders[] = $this->order(sprintf('ord-%s-%s-%04d', $outletRef, str_replace('-', '', $date), $i + 1), $outletRef, $timezone, $date, $second, $faker);
        }

        return $orders;
    }

    /** @return array<string, mixed> */
    private function order(string $orderRef, string $outletRef, \DateTimeZone $timezone, string $date, int $second, Faker $faker): array
    {
        $orderType = Draw::weighted($faker, $this->archetype->orderTypeMix());
        $basket = $this->basket->draw($faker, $this->menu);
        $voided = Draw::chance($faker, $this->archetype->voidRate());
        // Always one draw, even for an order type with one method: skipping it would move every later draw of the day.
        $method = Draw::weighted($faker, $this->archetype->paymentMixOf($orderType));
        [$fastest, $slowest] = self::COMPLETION[$orderType];
        $duration = $faker->numberBetween($fastest, $slowest);

        $midnight = new \DateTimeImmutable("{$date} 00:00:00", $timezone);
        $placed = $midnight->setTimestamp($midnight->getTimestamp() + $second);
        $completed = $placed->setTimestamp($placed->getTimestamp() + $duration);

        $lines = [];
        $gross = 0;
        foreach ($basket as $i => $entry) {
            $net = $entry['quantity'] * $entry['item']->price;
            $lines[] = [
                'line_ref' => (string) ($i + 1),
                'item_ref' => $entry['item']->ref,
                'quantity' => $entry['quantity'],
                'unit_price' => $entry['item']->price,
                'discount' => 0,
                'net' => $net,
            ];
            $gross += $net;
        }
        $discount = 0;
        $net = $gross - $discount;
        $serviceCharge = in_array($orderType, $this->archetype->serviceChargeOrderTypes(), true)
            ? Pricing::percentOf($net, $this->archetype->serviceChargePercent())
            : 0;
        $tax = Pricing::percentOf($net + $serviceCharge, $this->archetype->taxPercent());
        $rounding = ! $voided && $method === 'cash' ? Pricing::cashRounding($net + $serviceCharge + $tax) : 0;
        $collected = $net + $serviceCharge + $tax + $rounding;
        $currency = $this->archetype->currency();

        return [
            'order_ref' => $orderRef,
            'outlet_ref' => $outletRef,
            'business_date' => $date,
            'placed_at' => $placed->format(Schema::DATETIME),
            'completed_at' => $completed->format(Schema::DATETIME),
            'status' => $voided ? Schema::STATUS_VOIDED : Schema::STATUS_COMPLETED,
            // Set by Channels::assign, from a stream of its own; the key is here so the format's key order holds.
            'channel' => null,
            'order_type' => $orderType,
            'customer_ref' => null,
            'lines' => $lines,
            'totals' => [
                'currency' => $currency,
                'gross' => $gross,
                'discount' => $discount,
                'net' => $net,
                'service_charge' => $serviceCharge,
                'tax' => $tax,
                'rounding' => $rounding,
                'collected' => $collected,
            ],
            'payments' => $voided ? [] : [['method' => $method, 'amount' => $collected]],
        ];
    }
}
