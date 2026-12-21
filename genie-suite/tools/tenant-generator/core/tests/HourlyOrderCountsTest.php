<?php

declare(strict_types=1);

use Genie\TenantGenerator\Core\Check\HourlyOrderCounts;
use Genie\TenantGenerator\Core\Format\Reader;

const KOPI_LANE_TTDI = 'KOPI-LANE-TAMAN-TUN-DR-ISMAIL';

/** The kopitiam's 2 days to 2026-11-30, verified. */
function twoDayReader(): Reader
{
    static $reader = null;
    if ($reader === null) {
        $reader = Reader::open(generateTenant(anchor: '2026-11-30', days: 2));
        $reader->verify();
    }

    return $reader;
}

/** The hour written in an ISO 8601 timestamp, in its own offset. */
function writtenHour(string $timestamp): int
{
    return (int) substr($timestamp, 11, 2);
}

/** @return array<string, int> the cells' counts summed per business date */
function perDay(array $counts): array
{
    $days = [];
    foreach ($counts as $key => $count) {
        $date = HourlyOrderCounts::parts($key)['business_date'];
        $days[$date] = ($days[$date] ?? 0) + $count;
    }
    ksort($days);

    return $days;
}

it('counts completed orders by the hour they were placed, and their days add up to expected.json', function (): void {
    $counts = HourlyOrderCounts::byPlacedHour(twoDayReader());
    $expected = [];
    foreach (twoDayReader()->expected()['days'] as $day) {
        $expected[$day['business_date']] = $day['orders'];
    }

    expect(perDay($counts))->toBe($expected)
        ->and(array_sum($counts))->toBeGreaterThan(0);
    foreach (array_keys($counts) as $key) {
        expect($key)->toMatch('/^'.KOPI_LANE_TTDI.'\|2026-11-(29|30)\|([0-9]|1[0-9]|2[0-3])$/');
    }
});

it('puts an order placed in one hour and completed in the next in a different cell under each rule', function (): void {
    $order = null;
    foreach (twoDayReader()->orders() as $candidate) {
        if ($candidate['status'] === 'completed' && writtenHour($candidate['placed_at']) !== writtenHour($candidate['completed_at'])) {
            $order = $candidate;
            break;
        }
    }
    expect($order)->not->toBeNull();

    $placed = HourlyOrderCounts::key(KOPI_LANE_TTDI, $order['business_date'], writtenHour($order['placed_at']));
    $completed = HourlyOrderCounts::key(KOPI_LANE_TTDI, $order['business_date'], writtenHour($order['completed_at']));
    $byPlaced = HourlyOrderCounts::byPlacedHour(twoDayReader());
    $byCompleted = HourlyOrderCounts::byCompletedHour(twoDayReader(), false, null);

    // Both rules count every completed order; they disagree only on its hour.
    expect(array_sum($byCompleted))->toBe(array_sum($byPlaced))
        ->and($byPlaced)->not->toBe($byCompleted)
        ->and($placed)->not->toBe($completed);

    // Counted by hand from the hour written in each timestamp: the order is in its placed hour under one rule and its
    // completed hour under the other.
    $byHand = function (string $field): array {
        $counts = [];
        foreach (twoDayReader()->orders() as $candidate) {
            if ($candidate['status'] === 'completed') {
                $key = HourlyOrderCounts::key(KOPI_LANE_TTDI, $candidate['business_date'], writtenHour($candidate[$field]));
                $counts[$key] = ($counts[$key] ?? 0) + 1;
            }
        }

        return $counts;
    };
    expect($byPlaced)->toBe($byHand('placed_at'))
        ->and($byCompleted)->toBe($byHand('completed_at'))
        ->and($byPlaced[$placed])->toBeGreaterThan(0)
        ->and($byCompleted[$completed])->toBeGreaterThan(0);
});

it('leaves voided orders out', function (): void {
    $all = $voided = 0;
    foreach (twoDayReader()->orders() as $order) {
        $all++;
        $voided += $order['status'] === 'voided' ? 1 : 0;
    }

    expect($voided)->toBeGreaterThan(0)
        ->and(array_sum(HourlyOrderCounts::byPlacedHour(twoDayReader())))->toBe($all - $voided)
        ->and(array_sum(HourlyOrderCounts::byCompletedHour(twoDayReader(), false, null)))->toBe($all - $voided);
});

it('counts only customers\' orders, through a date, for the CDP\'s Members', function (): void {
    $days = twoDayReader()->expected()['days'];
    $members = HourlyOrderCounts::byCompletedHour(twoDayReader(), true, null);
    $throughFirst = HourlyOrderCounts::byCompletedHour(twoDayReader(), true, '2026-11-29');

    expect(perDay($members))->toBe(['2026-11-29' => $days[0]['customer_orders'], '2026-11-30' => $days[1]['customer_orders']])
        ->and(perDay($throughFirst))->toBe(['2026-11-29' => $days[0]['customer_orders']])
        ->and(HourlyOrderCounts::byCompletedHour(twoDayReader(), false, '2026-11-28'))->toBe([]);
});

it('counts only the orders completed by a cutoff, by the hour placed', function (): void {
    // Mid-morning of the last day: some orders completed, some placed but not yet completed, the rest still to come.
    $cutoff = new DateTimeImmutable('2026-11-30T10:00:00+08:00');
    $completedBy = $placedBeforeButCompletedAfter = 0;
    foreach (twoDayReader()->orders() as $order) {
        if ($order['status'] !== 'completed') {
            continue;
        }
        $completed = new DateTimeImmutable($order['completed_at']);
        $completedBy += $completed <= $cutoff ? 1 : 0;
        $placedBeforeButCompletedAfter += new DateTimeImmutable($order['placed_at']) <= $cutoff && $completed > $cutoff ? 1 : 0;
    }
    $all = array_sum(HourlyOrderCounts::byPlacedHour(twoDayReader()));

    expect($completedBy)->toBeGreaterThan(perDay(HourlyOrderCounts::byPlacedHour(twoDayReader()))['2026-11-29'])
        ->and($completedBy)->toBeLessThan($all)
        ->and($placedBeforeButCompletedAfter)->toBeGreaterThan(0)
        ->and(array_sum(HourlyOrderCounts::byPlacedHour(twoDayReader(), $cutoff)))->toBe($completedBy);
});

it('excludes an order placed before the cutoff but completed after it', function (): void {
    $order = null;
    foreach (twoDayReader()->orders() as $candidate) {
        if ($candidate['status'] === 'completed' && writtenHour($candidate['placed_at']) !== writtenHour($candidate['completed_at'])) {
            $order = $candidate;
            break;
        }
    }
    expect($order)->not->toBeNull();

    // A second before it completed, then the instant it completed: the same instant written in UTC, so the offset counts.
    $completed = new DateTimeImmutable($order['completed_at']);
    $before = $completed->modify('-1 second')->setTimezone(new DateTimeZone('UTC'));
    $at = $completed->setTimezone(new DateTimeZone('UTC'));
    $placedKey = HourlyOrderCounts::key(KOPI_LANE_TTDI, $order['business_date'], writtenHour($order['placed_at']));

    expect((HourlyOrderCounts::byPlacedHour(twoDayReader(), $at)[$placedKey] ?? 0) - (HourlyOrderCounts::byPlacedHour(twoDayReader(), $before)[$placedKey] ?? 0))->toBeGreaterThanOrEqual(1);
});

it('counts every order with no cutoff, and with one after the last order', function (): void {
    $after = new DateTimeImmutable('2026-12-02T00:00:00+08:00');

    expect(HourlyOrderCounts::byPlacedHour(twoDayReader(), null))->toBe(HourlyOrderCounts::byPlacedHour(twoDayReader()))
        ->and(HourlyOrderCounts::byPlacedHour(twoDayReader(), $after))->toBe(HourlyOrderCounts::byPlacedHour(twoDayReader()))
        ->and(HourlyOrderCounts::byPlacedHour(twoDayReader(), new DateTimeImmutable('2026-11-28T23:59:59+08:00')))->toBe([]);
});

it('compares cells, counting a missing one as 0, and passes only with no mismatch and some orders', function (): void {
    $a = HourlyOrderCounts::key('OUT', '2026-11-30', 9);
    $b = HourlyOrderCounts::key('OUT', '2026-11-30', 10);
    $c = HourlyOrderCounts::key('OUT', '2026-11-30', 13);

    $equal = HourlyOrderCounts::compare([$a => 2, $b => 3], [$b => 3, $a => 2]);
    expect($equal->passed())->toBeTrue()
        ->and([$equal->cells, $equal->expectedTotal, $equal->actualTotal, $equal->mismatches])->toBe([2, 5, 5, []])
        ->and($equal->summary())->toBe('2 cells, 5 orders expected, 5 found, 0 mismatches');

    $differ = HourlyOrderCounts::compare([$a => 2, $b => 3], [$b => 4, $c => 1]);
    expect($differ->passed())->toBeFalse()
        ->and([$differ->cells, $differ->expectedTotal, $differ->actualTotal])->toBe([3, 5, 5])
        // In natural order: hour 9 before 10.
        ->and($differ->mismatches)->toBe([[$a, 2, 0], [$b, 3, 4], [$c, 0, 1]])
        ->and($differ->mismatchLines(2))->toBe(['2026-11-30 09 OUT expected 2 actual 0', '2026-11-30 10 OUT expected 3 actual 4']);

    expect($differ->report('POS Orders', 2))->toBe([
        'POS Orders: 3 cells, 5 orders expected, 5 found, 3 mismatches',
        '  2026-11-30 09 OUT expected 2 actual 0',
        '  2026-11-30 10 OUT expected 3 actual 4',
        '  (and 1 more)',
    ])
        ->and($equal->report('POS Orders'))->toBe(['POS Orders: 2 cells, 5 orders expected, 5 found, 0 mismatches']);

    expect(HourlyOrderCounts::compare([], [])->passed())->toBeFalse()
        ->and(HourlyOrderCounts::compare([$a => 1], [])->mismatches)->toBe([[$a, 1, 0]]);
});

it('splits a key into its parts', function (): void {
    expect(HourlyOrderCounts::parts(HourlyOrderCounts::key(KOPI_LANE_TTDI, '2026-11-30', 7)))
        ->toBe(['outlet_id' => KOPI_LANE_TTDI, 'business_date' => '2026-11-30', 'hour' => 7])
        ->and(fn () => HourlyOrderCounts::parts('OUT|2026-11-30'))->toThrow(InvalidArgumentException::class);
});
