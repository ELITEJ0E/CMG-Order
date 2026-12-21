<?php

namespace App\Customer\Members;

use App\Customer\BusinessDay;
use App\Customer\Moments\MemberRhythm;
use App\Customer\Moments\StageRule;
use App\Customer\Offers\IssueOutreach;
use App\Customer\Orders\OrderColumn;
use App\Customer\Orders\OrderLedger;
use App\Customer\Orders\PosOrder;
use App\Customer\Orders\PosOrderLine;
use App\Customer\Orders\RecordOrderSort;
use App\Customer\Vouchers\MemberVoucher;
use App\Customer\Vouchers\MemberVoucherStatus;
use App\Customer\Vouchers\VoucherStatus;
use App\Customer\Whatsapp\WhatsappDelivery;
use App\Customer\Whatsapp\WhatsappDeliveryStatus;
use App\Messaging\Whatsapp\WhatsappFailure;
use App\Warehouse\FactsAsOf;
use App\Warehouse\MemberFacts;
use Carbon\CarbonImmutable;
use Throwable;

/**
 * A Member's profile beyond their own fields (slice 15, D11 to D14, D3): where they stand, live from their rhythm as
 * All Members shows it; what they prefer, from the warehouse as of its last build (D6); every order, a page at a time,
 * with what their Visits add up to; what they buy; the Vouchers in their Wallet; and the messages sent to them.
 */
final readonly class MemberRecord
{
    /** The profile lists this many orders a page. */
    public const int ORDERS_PER_PAGE = 10;

    /** The Orders tab's columns, each sorting from its header (prototype v1.1 `member.html`, `data-sort="self"`). */
    public const array ORDER_SORTS = ['order', 'date', 'channel', 'outlet', 'net', 'points', 'runningTotal', 'pointsExpire'];

    /** Orders by Month runs back this many months, this one included. */
    public const int MONTHS = 12;

    /** Top Items lists this many. */
    public const int TOP_ITEMS = 5;

    /** The Wallet and Messages panels list this many of the latest, with the total. */
    public const int LATEST_SHOWN = 50;

    public function __construct(private MemberFacts $facts) {}

    /**
     * Their Visits and spend, Lifecycle Stage and rhythm, live: a Member who never visited has no rhythm.
     *
     * @return array{visits: int, spent: int, averageSpend: int|null, firstVisit: string|null, lastVisit: string|null, quietDays: int|null, usualGap: float|null, rhythm: string, stage: string}
     */
    public function engagement(Member $member): array
    {
        // The business day as a calendar date, as the rhythm's days are, so days apart count whole.
        $today = CarbonImmutable::parse(BusinessDay::today()->toDateString());
        $rhythm = MemberRhythm::query()
            ->whereKey($member->id)
            ->select('member_rhythms.*')
            ->selectRaw(MemberColumn::RHYTHM_SQL.' as rhythm')
            ->first();
        $lastVisit = $rhythm === null ? null : CarbonImmutable::parse($rhythm->last_visit_on->toDateString());
        $visits = $rhythm->visits ?? 0;
        $spent = $rhythm->spent ?? 0;

        return [
            'visits' => $visits,
            'spent' => $spent,
            // Rounded as All Members rounds it, so the two agree.
            'averageSpend' => $visits === 0 ? null : (int) round($spent / $visits),
            'firstVisit' => $rhythm?->first_visit_on->toDateString(),
            'lastVisit' => $lastVisit?->toDateString(),
            'quietDays' => $lastVisit === null ? null : (int) $lastVisit->diffInDays($today, absolute: false),
            'usualGap' => $rhythm?->usual_gap_days === null ? null : (float) $rhythm->usual_gap_days,
            'rhythm' => $rhythm === null ? 'not_known_yet' : (string) $rhythm->getAttribute('rhythm'),
            'stage' => StageRule::of($lastVisit, $rhythm?->usual_gap_days, $today)->value,
        ];
    }

    /**
     * Where they usually go, how they order, when and how they pay (D12), from the warehouse as of its last build. The profile still
     * opens when the warehouse cannot be read, or has not built the Member yet: these are then unknown.
     *
     * @return array{asOf: string|null, favouriteOutlet: string|null, favouriteOutletShare: float|null, mainChannel: string|null, mainOrderType: string|null, mainDayPart: string|null, mainPayment: string|null}
     */
    public function preferences(Member $member): array
    {
        $none = ['asOf' => null, 'favouriteOutlet' => null, 'favouriteOutletShare' => null, 'mainChannel' => null, 'mainOrderType' => null, 'mainDayPart' => null, 'mainPayment' => null];

        try {
            $asOf = FactsAsOf::latest();
            $facts = $asOf === null ? null : $this->facts->profiles()->where('member_id', $member->id)
                ->first(['favourite_outlet_id', 'top_outlet_share', 'main_channel', 'main_order_type', 'main_day_part', 'main_payment']);
        } catch (Throwable $e) {
            report($e);

            return $none;
        }

        if ($facts === null) {
            return [...$none, 'asOf' => $asOf?->date->toDateString()];
        }

        return [
            'asOf' => $asOf?->date->toDateString(),
            'favouriteOutlet' => $facts->favourite_outlet_id,
            'favouriteOutletShare' => $facts->top_outlet_share === null ? null : (float) $facts->top_outlet_share,
            'mainChannel' => $facts->main_channel,
            'mainOrderType' => $facts->main_order_type,
            'mainDayPart' => $facts->main_day_part,
            // How they usually pay (CDP v1.1 gaps W6): the method that paid most of each Visit, most often.
            'mainPayment' => $facts->main_payment,
        ];
    }

    /**
     * Every order of the Member, voided ones included, newest first (D14) or in the sort asked for, which sorts the whole
     * list. Each Visit carries the running total of what their Visits came to up to it, oldest first, so the newest
     * one's is their Total Spent, whatever the sort; a voided order has none, as it counts for nothing.
     *
     * @return array{rows: list<array<string, mixed>>, page: int, lastPage: int, from: int, to: int, total: int, sort: string}
     */
    public function orders(Member $member, int $page, ?RecordOrderSort $sort = null): array
    {
        $sort ??= RecordOrderSort::from(null, self::ORDER_SORTS);
        $total = PosOrder::query()->where('member_id', $member->id)->count();
        $lastPage = max(1, (int) ceil($total / self::ORDERS_PER_PAGE));
        $page = max(1, min($page, $lastPage));
        $offset = ($page - 1) * self::ORDERS_PER_PAGE;
        $today = BusinessDay::today()->toDateString();

        // What each order adds, as member_rhythms and the warehouse count it: its net (OrderColumn::NET_SQL).
        $running = PosOrder::query()
            ->where('member_id', $member->id)
            ->select('id')
            ->selectRaw('sum('.OrderColumn::NET_SQL.') over (order by pos_orders.completed_at, pos_orders.id) as running_total');

        $rows = $sort->apply(
            PosOrder::query()
                ->asRow()
                ->joinSub($running->toBase(), 'running', 'running.id', '=', 'pos_orders.id')
                ->addSelect('running.running_total'),
            ['runningTotal' => ['running.running_total']],
        )
            ->offset($offset)
            ->limit(self::ORDERS_PER_PAGE)
            ->get()
            ->map(fn (PosOrder $order): array => [
                ...OrderLedger::row($order),
                'runningTotal' => $order->voided_at === null ? (int) $order->getAttribute('running_total') : null,
                // Points expire on their day, as ExpirePoints takes them.
                'pointsExpired' => $order->points_expire_on !== null && $order->points_expire_on->toDateString() <= $today,
            ])
            ->all();

        return [
            'rows' => $rows,
            'page' => $page,
            'lastPage' => $lastPage,
            'from' => $rows === [] ? 0 : $offset + 1,
            'to' => $offset + count($rows),
            'total' => $total,
            'sort' => $sort->value(),
        ];
    }

    /**
     * Their orders each month (CDP hi-fi `member.html`'s Orders by Month): the orders not voided, as their Visits count
     * them, by the business date's month, the last twelve months to this one, oldest first, a month with none at 0.
     *
     * @return list<array{month: string, orders: int}>
     */
    public function months(Member $member): array
    {
        $first = BusinessDay::today()->startOfMonth()->subMonths(self::MONTHS - 1);
        $counts = PosOrder::query()
            ->where('member_id', $member->id)
            ->whereNull('voided_at')
            ->where('business_date', '>=', $first->toDateString())
            ->groupByRaw("to_char(business_date, 'YYYY-MM')")
            ->selectRaw("to_char(business_date, 'YYYY-MM') as month, count(*) as orders")
            ->toBase()
            ->pluck('orders', 'month');

        return array_map(function (int $offset) use ($first, $counts): array {
            $month = $first->addMonths($offset)->format('Y-m');

            return ['month' => $month, 'orders' => (int) ($counts[$month] ?? 0)];
        }, range(0, self::MONTHS - 1));
    }

    /**
     * What the Member orders (D13; CDP hi-fi `member.html`'s What They Order), live from the lines of their orders not
     * voided, as their Visits count them; refunds leave what they ordered as it was. The top items are the items in
     * most of their orders, with the share of those orders. Only orders that kept their lines count.
     *
     * @return array{orders: int, top: list<array{item: string, category: string|null, orders: int, share: float}>}
     */
    public function items(Member $member): array
    {
        $lines = PosOrderLine::query()
            ->join('pos_orders', function ($join): void {
                $join->on('pos_orders.tenant_id', '=', 'pos_order_lines.tenant_id')
                    ->on('pos_orders.pos_order_id', '=', 'pos_order_lines.pos_order_id');
            })
            ->where('pos_orders.member_id', $member->id)
            ->whereNull('pos_orders.voided_at')
            ->toBase();

        $orders = (int) (clone $lines)->distinct()->count('pos_order_lines.pos_order_id');

        if ($orders === 0) {
            return ['orders' => 0, 'top' => []];
        }

        $top = $lines
            // An item keeps one category; should two lines disagree, the first by ID stands.
            ->selectRaw('pos_order_lines.item_id, min(pos_order_lines.category_id) as category_id, count(distinct pos_order_lines.pos_order_id) as orders, sum(pos_order_lines.qty) as qty')
            ->groupBy('pos_order_lines.item_id')
            ->orderByDesc('orders')
            ->orderByDesc('qty')
            ->orderBy('pos_order_lines.item_id')
            ->limit(self::TOP_ITEMS)
            ->get()
            ->map(fn (object $row): array => [
                'item' => $row->item_id,
                'category' => $row->category_id,
                'orders' => (int) $row->orders,
                'share' => (int) $row->orders / $orders,
            ])
            ->all();

        return ['orders' => $orders, 'top' => $top];
    }

    /**
     * The copies of Vouchers in the Member's Wallet, newest first (D3): held, paused (a Direct to Wallet Voucher's, out
     * of the app's Wallet until it is resumed), used, or expired unused (its Voucher ended, or its last valid day passed,
     * as the Wallet the app shows leaves it out), each with the Campaign or
     * Automation that issued it, or the Segment issue or Reward it came from.
     *
     * @return array{total: int, held: int, latest: list<array<string, mixed>>}
     */
    public function wallet(Member $member): array
    {
        $now = now();
        $copies = MemberVoucher::query()
            ->with(['voucher', 'offerIssue'])
            ->where('member_id', $member->id)
            ->orderByDesc('issued_at')
            ->orderByDesc('id')
            ->limit(self::LATEST_SHOWN)
            ->get();
        $outreach = IssueOutreach::of($copies->pluck('offerIssue')->filter()->keyBy('id'));
        // A paused Direct to Wallet Voucher's copy is out of the app's Wallet until it is resumed (ADR-049): held, but
        // paused, not expired.
        $paused = fn (MemberVoucher $copy): bool => $copy->voucher->isDirect() && $copy->voucher->status === VoucherStatus::Paused && ! $copy->voucher->isEnded();
        $status = fn (MemberVoucher $copy): string => match (true) {
            $copy->status === MemberVoucherStatus::Used => 'used',
            $copy->voucher->termsOf($copy)->expiredAt($now) => 'expired',
            $paused($copy) => 'paused',
            ! $copy->voucher->copyUsable($copy) => 'expired',
            default => 'held',
        };

        return [
            'total' => $copies->count() < self::LATEST_SHOWN ? $copies->count() : MemberVoucher::query()->where('member_id', $member->id)->count(),
            'latest' => $copies->map(fn (MemberVoucher $copy): array => [
                'id' => $copy->id,
                'voucherId' => $copy->voucher_id,
                'voucher' => $copy->voucher->name,
                'status' => $status($copy),
                'kind' => $copy->voucher->kind->value,
                // Null for a Direct to Wallet Voucher that lasts until paused (ADR-049).
                'validUntil' => $copy->voucher->termsOf($copy)->validUntil?->toDateString(),
                'issuedAt' => $copy->issued_at->toIso8601String(),
                'usedAt' => $copy->used_at?->toIso8601String(),
                'source' => $copy->offerIssue?->source,
                'sourceName' => $copy->offerIssue?->source_name,
                'outreach' => $outreach[$copy->offer_issue_id] ?? null,
            ])->all(),
        ];
    }

    /**
     * Whether WhatsApp last said their number is not on WhatsApp (v1.1 `member.html`'s "No WhatsApp: number not on
     * WhatsApp"): the latest WhatsApp to them with an outcome failed for that. Known only once a message has gone out.
     */
    public function notOnWhatsapp(Member $member): bool
    {
        $latest = WhatsappDelivery::query()
            ->where('member_id', $member->id)
            ->whereIn('status', [WhatsappDeliveryStatus::Delivered, WhatsappDeliveryStatus::Failed])
            ->orderByRaw('coalesce(delivered_at, failed_at, queued_at) desc')
            ->orderByDesc('id')
            ->first(['failure_reason']);

        return $latest?->failure_reason === WhatsappFailure::NotOnWhatsapp;
    }
}
