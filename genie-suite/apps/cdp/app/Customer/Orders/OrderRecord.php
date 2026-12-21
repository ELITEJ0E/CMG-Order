<?php

namespace App\Customer\Orders;

use App\Analytics\Stage;
use App\Customer\BusinessDay;
use App\Customer\Loyalty\MemberPoints;
use App\Customer\Loyalty\PointEntry;
use App\Customer\Loyalty\PointKind;
use App\Customer\Members\Member;
use App\Customer\Moments\MemberRhythm;
use App\Customer\Offers\IssueOutreach;
use App\Customer\Offers\OfferIssue;
use App\Customer\Reservations\Reservation;
use App\Customer\Reservations\ReservationKind;
use App\Customer\Reservations\ReservationStatus;
use App\Warehouse\FactsAsOf;
use App\Warehouse\MemberFacts;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;

/**
 * One POS Order as its page shows it (slice 12d, D10): every field, its lines with what refunds took off them, how
 * its total was reached, its points and Voucher, and for a Member, their orders so far.
 */
final readonly class OrderRecord
{
    /** Other orders from the Member, a page at a time. */
    public const OTHERS_PER_PAGE = 10;

    /** Other Orders' columns, each sorting from its header (prototype v1.1 `transaction.html`, `data-sort="self"`). */
    public const array OTHERS_SORTS = ['order', 'date', 'outlet', 'channel', 'orderType', 'total', 'points'];

    public function __construct(private MemberFacts $facts) {}

    /**
     * @return array<string, mixed>
     */
    public function read(PosOrder $order, int $othersPage, ?RecordOrderSort $othersSort = null): array
    {
        $othersSort ??= RecordOrderSort::from(null, self::OTHERS_SORTS);
        $order = PosOrder::query()->asRow()->whereKey($order->id)->firstOrFail();
        $order->load(['lines', 'refunds.lines', 'payments']);
        $member = $order->member_id === null ? null : Member::withTrashed()->find($order->member_id);

        return [
            'order' => [
                ...OrderLedger::row($order),
                'version' => $order->order_version,
                'completedAt' => $order->completed_at->toIso8601String(),
                'voidedAt' => $order->voided_at?->toIso8601String(),
            ],
            'lines' => self::lines($order),
            'refunds' => $order->refunds->map(fn (PosOrderRefund $refund): array => [
                'id' => $refund->id,
                'refundedAt' => $refund->refunded_at->toIso8601String(),
                'refundTotal' => $refund->refund_total,
                'counted' => $refund->counted,
                'lines' => $refund->lines->map(fn (PosOrderRefundLine $line): array => $line->only(['line_id', 'qty', 'amount']))->all(),
            ])->all(),
            // How it was paid, as sent (ADR-041), and what its cash vouchers paid.
            'payments' => $order->payments->map(fn (PosOrderPayment $payment): array => $payment->only(['position', 'method', 'provider', 'amount']))->all(),
            'cashVoucherPaid' => $order->cash_voucher_paid,
            'points' => self::points($order),
            'vouchers' => self::vouchers($order),
            'member' => $member === null ? null : $this->member($member, $order),
            'others' => $member === null || $member->trashed() ? null : self::others($order, $othersPage, $othersSort),
        ];
    }

    /**
     * Each line, with the qty and amount its refunds took off it. Refund lines name a `line_id`, which the contract
     * does not make unique, so they count against its first line.
     *
     * @return list<array<string, mixed>>
     */
    private static function lines(PosOrder $order): array
    {
        $refunded = $order->refunds->flatMap->lines->groupBy('line_id')
            ->map(fn (Collection $lines): array => ['qty' => (int) $lines->sum('qty'), 'amount' => (int) $lines->sum('amount')]);
        $seen = [];

        return $order->lines->map(function (PosOrderLine $line) use ($refunded, &$seen): array {
            $first = ! isset($seen[$line->line_id]);
            $seen[$line->line_id] = true;

            return [
                ...$line->only(['position', 'line_id', 'item_id', 'category_id', 'combo_id', 'qty', 'unit_price', 'promotion_discount', 'voucher_discount', 'net']),
                'refundedQty' => $first ? ($refunded[$line->line_id]['qty'] ?? 0) : 0,
                'refunded' => $first ? ($refunded[$line->line_id]['amount'] ?? 0) : 0,
            ];
        })->all();
    }

    /**
     * What the order earned, at what rate and tier, what was spent on it at the till, and every entry since.
     *
     * @return array<string, mixed>
     */
    private static function points(PosOrder $order): array
    {
        $entries = PointEntry::query()->where('pos_order_id', $order->pos_order_id)->orderBy('id')->get();
        $earn = $entries->last(fn (PointEntry $entry): bool => $entry->kind === PointKind::Earn && $entry->member_id === $order->member_id);
        $spends = Reservation::query()
            ->where('pos_order_id', $order->pos_order_id)
            ->where('kind', ReservationKind::Points)
            ->where('status', ReservationStatus::Confirmed)
            ->orderBy('confirmed_at')
            ->get();

        return [
            'earned' => $order->points_earned,
            // Millionths of a point per RM1: the base rate times the tier's multiplier.
            'earnRate' => $earn?->earn_rate,
            'tier' => $order->tier,
            'expiresOn' => $order->points_expire_on?->toDateString(),
            'spent' => $order->points_spent,
            'spends' => $spends->map(fn (Reservation $reservation): array => [
                'points' => (int) $reservation->points,
                'discount' => $reservation->discount,
                'late' => $reservation->confirmed_late,
            ])->all(),
            'entries' => $entries->map(fn (PointEntry $entry): array => [
                'id' => $entry->id,
                'kind' => $entry->kind->value,
                'points' => $entry->points,
                'recordedAt' => $entry->recorded_at->toIso8601String(),
            ])->all(),
        ];
    }

    /**
     * The Voucher copies the order used, each with its Voucher and the outreach that issued it. The order is
     * credited to the outreach that went out last (ADR-034), unless it was voided or gave its copies back.
     *
     * @return array{used: list<array<string, mixed>>, credited: array<string, mixed>|null}
     */
    private static function vouchers(PosOrder $order): array
    {
        $reservations = Reservation::query()
            ->with('memberVoucher.voucher')
            ->where('pos_order_id', $order->pos_order_id)
            ->whereIn('kind', [ReservationKind::Voucher, ReservationKind::CashVoucher])
            ->where('status', ReservationStatus::Confirmed)
            ->orderBy('confirmed_at')
            ->get();
        $issues = OfferIssue::query()->whereKey($reservations->pluck('memberVoucher.offer_issue_id')->filter()->unique()->values())->get()->keyBy('id');
        $outreach = IssueOutreach::of($issues);

        $used = $reservations->map(function (Reservation $reservation) use ($issues, $outreach): array {
            $issueId = $reservation->memberVoucher?->offer_issue_id;
            $issue = $issueId === null ? null : $issues->get($issueId);

            return [
                'id' => $reservation->id,
                'voucherId' => $reservation->memberVoucher?->voucher_id,
                'voucher' => $reservation->memberVoucher?->voucher->name,
                'kind' => $reservation->memberVoucher?->voucher->kind->value ?? ($reservation->kind === ReservationKind::CashVoucher ? 'cash' : 'discount'),
                // Bonus points' multiplier in percent (HITL 27): the order's earned points include their bonus.
                'pointsMultiplier' => $reservation->memberVoucher?->voucher->points_multiplier,
                'discount' => $reservation->discount,
                'returned' => $reservation->returned_at !== null,
                'source' => $issue?->source,
                'sourceName' => $issue?->source_name,
                'outreach' => $issueId === null ? null : ($outreach[$issueId] ?? null),
            ];
        });

        $credited = $order->voided_at !== null ? null : $used
            ->filter(fn (array $copy): bool => ! $copy['returned'] && $copy['outreach'] !== null)
            ->sortByDesc(fn (array $copy): string => $copy['outreach']['wentOutAt'])
            ->first()['outreach'] ?? null;

        return ['used' => $used->values()->all(), 'credited' => $credited];
    }

    /**
     * The Member, all time (D10): their tier now, Lifecycle Stage as of the last Closed Day, and their Visits.
     *
     * @return array<string, mixed>
     */
    private function member(Member $member, PosOrder $order): array
    {
        if ($member->trashed()) {
            // Anonymised (HITL 10b): their Member ID only.
            return ['id' => $member->id, 'anonymised' => true];
        }

        $visits = PosOrder::query()->where('member_id', $member->id)->whereNull('voided_at')
            ->selectRaw('count(*) as orders, coalesce(sum(collected - refunded), 0) as spent, min(completed_at) as first, max(completed_at) as last')
            ->toBase()->first();
        $position = $order->voided_at !== null ? null : PosOrder::query()->where('member_id', $member->id)->whereNull('voided_at')
            ->where(fn ($query) => $query->where('completed_at', '<', $order->completed_at)
                ->orWhere(fn ($query) => $query->where('completed_at', $order->completed_at)->where('id', '<=', $order->id)))
            ->count();
        $orders = (int) $visits->orders;
        // Their rhythm, live, for Status's tip (v1.1 `transaction.html`): how long since their last order, and their usual gap.
        $rhythm = MemberRhythm::query()->whereKey($member->id)->first(['member_id', 'usual_gap_days', 'last_visit_on']);
        $today = CarbonImmutable::parse(BusinessDay::today()->toDateString());

        return [
            'id' => $member->id,
            'anonymised' => false,
            'tier' => MemberPoints::query()->where('member_id', $member->id)->value('tier'),
            ...$this->stage($member),
            'orders' => $orders,
            'position' => $position,
            'spent' => (int) $visits->spent,
            'average' => $orders === 0 ? 0 : intdiv((int) $visits->spent, $orders),
            'firstOrderAt' => $visits->first === null ? null : CarbonImmutable::parse($visits->first)->toIso8601String(),
            'lastOrderAt' => $visits->last === null ? null : CarbonImmutable::parse($visits->last)->toIso8601String(),
            'usualGap' => $rhythm?->usual_gap_days === null ? null : (float) $rhythm->usual_gap_days,
            'quietDays' => $rhythm === null ? null : (int) CarbonImmutable::parse($rhythm->last_visit_on->toDateString())->diffInDays($today, absolute: false),
        ];
    }

    /**
     * The Member's Lifecycle Stage from the warehouse, as of its last build. The page still opens when the warehouse
     * cannot be read.
     *
     * @return array{stage: string|null, stageLabel: string|null, stageAsOf: string|null}
     */
    private function stage(Member $member): array
    {
        try {
            $asOf = FactsAsOf::latest();
            $stage = $asOf === null ? null : Stage::tryFrom((string) $this->facts->profiles()->where('member_id', $member->id)->value('lifecycle_stage'));

            return ['stage' => $stage?->value, 'stageLabel' => $stage?->label(), 'stageAsOf' => $asOf?->date->toDateString()];
        } catch (QueryException $exception) {
            report($exception);

            return ['stage' => null, 'stageLabel' => null, 'stageAsOf' => null];
        }
    }

    /**
     * The Member's other orders, voided ones included, newest first or in the sort asked for, which sorts them all.
     *
     * @return array{rows: list<array<string, mixed>>, page: int, lastPage: int, from: int, to: int, total: int, sort: string}
     */
    private static function others(PosOrder $order, int $page, RecordOrderSort $sort): array
    {
        $others = PosOrder::query()->where('member_id', $order->member_id)->whereKeyNot($order->id);
        $total = (clone $others)->count();
        $lastPage = max(1, (int) ceil($total / self::OTHERS_PER_PAGE));
        $page = max(1, min($page, $lastPage));
        $rows = $sort->apply($others->asRow())
            ->offset(($page - 1) * self::OTHERS_PER_PAGE)
            ->limit(self::OTHERS_PER_PAGE)
            ->get()
            ->map(fn (PosOrder $other): array => OrderLedger::row($other))
            ->all();

        return [
            'rows' => $rows,
            'page' => $page,
            'lastPage' => $lastPage,
            'from' => $rows === [] ? 0 : ($page - 1) * self::OTHERS_PER_PAGE + 1,
            'to' => ($page - 1) * self::OTHERS_PER_PAGE + count($rows),
            'total' => $total,
            'sort' => $sort->value(),
        ];
    }
}
