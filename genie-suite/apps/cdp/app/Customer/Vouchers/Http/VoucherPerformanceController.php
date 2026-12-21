<?php

namespace App\Customer\Vouchers\Http;

use App\Analytics\Period;
use App\Customer\BusinessDay;
use App\Customer\Orders\OrderLedger;
use App\Customer\Orders\OrderNames;
use App\Customer\Vouchers\Voucher;
use App\Customer\Vouchers\VoucherPerformance;
use App\Customer\Vouchers\VoucherRows;
use App\Customer\Vouchers\VoucherStages;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Voucher Performance (CDP hi-fi v1.0 `voucher-performance.html`, HITL 3 group A): every Voucher's uses in the chosen
 * dates, what they cost and brought in, who made them and whether they came back. Analytics, read-only for everyone
 * with `cdp.view`, for Tenants with the Mobile App. Live from the POS Orders up to today, as each Voucher's page is, so
 * the two read the same days; the warehouse's stage history gives Won Back. Each Voucher opens its page, for
 * everyone who sees this one (HITL 53).
 *
 * Each figure card opens the figure's page (`vouchers-used.html`, `discount-given.html`, `voucher-order-sales.html`,
 * `voucher-roi.html`): its trend against the period before, beside another figure or up to four Vouchers (Compare
 * vouchers, in the URL's `with`, which reloads `compared` only), and its breakdown.
 */
final class VoucherPerformanceController
{
    /** A figure page's slug, the prototype's file name, and the figure it reads. */
    public const array MEASURES = [
        'vouchers-used' => 'used',
        'discount-given' => 'discount',
        'voucher-order-sales' => 'sales',
        'voucher-roi' => 'roi',
    ];

    public function index(Request $request, OrderLedger $ledger, VoucherPerformance $performance): Response
    {
        $period = $ledger->period($request);

        return Inertia::render('Vouchers/Performance', [
            // With none yet the page says so and offers the first, as the prototype's empty card.
            'hasVouchers' => Voucher::query()->exists(),
            'unavailable' => false,
            'period' => $period?->toArray(),
            'firstOrderOn' => $period?->firstOrderOn->toDateString(),
            'asOf' => BusinessDay::today()->toDateString(),
            'performance' => $period === null ? null : $performance->overview($period),
        ]);
    }

    public function show(Request $request, string $measure, OrderLedger $ledger, VoucherPerformance $performance, OrderNames $names, VoucherStages $stages): Response
    {
        $period = $ledger->period($request);
        $reading = null;
        $read = function () use (&$reading, $performance, $period): ?array {
            return $period === null ? null : ($reading ??= $performance->measure($period));
        };

        return Inertia::render('Vouchers/Measure', [
            'measure' => self::MEASURES[$measure],
            'hasVouchers' => fn (): bool => Voucher::query()->exists(),
            'unavailable' => false,
            'period' => $period?->toArray(),
            'firstOrderOn' => $period?->firstOrderOn->toDateString(),
            'asOf' => BusinessDay::today()->toDateString(),
            'performance' => $read,
            'voucherNames' => fn (): array => $read() === null ? [] : Voucher::query()->whereKey(array_column($read()['breakdown']['voucher'], 'key'))->pluck('name', 'id')->all(),
            'outletNames' => fn (): array => $read() === null ? [] : $names->of(array_column($read()['breakdown']['outlet'], 'key'))['outlets'],
            'compareWith' => fn (): array => $period === null ? [] : VoucherRows::compareWith($stages),
            'compared' => fn (): array => $period === null ? [] : VoucherRows::compared(Period::picks($request), null, $period, $performance),
        ]);
    }
}
