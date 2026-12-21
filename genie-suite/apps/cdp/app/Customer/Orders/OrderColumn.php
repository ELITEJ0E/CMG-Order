<?php

namespace App\Customer\Orders;

use App\Segments\DayPart;

/**
 * A column of All Transactions (slice 12d, D8): what it shows, in SQL on `pos_orders`, and how it filters and sorts.
 * Every filter and sort runs in the database (D8), so each column is one expression on the order's own row (D12).
 */
enum OrderColumn: string
{
    case Order = 'order';
    case Date = 'date';
    case Time = 'time';
    case DayPart = 'dayPart';
    case Outlet = 'outlet';
    case Channel = 'channel';
    case OrderType = 'orderType';
    case Status = 'status';
    /** How it was paid (prototype v1.1 `transactions.html` Payment): its payments' methods. */
    case Payment = 'payment';
    case Member = 'member';
    /** A Member's order or a Guest's (prototype v1.1 Customer); filtered through Member ID's filter. */
    case Customer = 'customer';
    case Tier = 'tier';
    case Items = 'items';
    case Gross = 'gross';
    case PromotionDiscount = 'promotionDiscount';
    case VoucherDiscount = 'voucherDiscount';
    case ServiceCharge = 'serviceCharge';
    case Tax = 'tax';
    case Total = 'total';
    case Refunded = 'refunded';
    case Net = 'net';
    case Points = 'points';
    case PointsSpent = 'pointsSpent';
    case PointsExpire = 'pointsExpire';
    case CapturedOffline = 'capturedOffline';

    /**
     * The midfi's columns, shown until a user picks their own, with the Net Total for its Grand Total: what an order
     * came to after refunds (the user, 2026-11-04).
     */
    public const array DEFAULTS = [self::Order, self::Date, self::Outlet, self::Channel, self::Member, self::Net, self::Points];

    /**
     * The Member's ID as staff read it, `CUS-000001` (HITL 7): the UUID stays the key and is never shown.
     */
    public const string MEMBER_CODE_SQL = '(select members.code from members where members.id = pos_orders.member_id)';

    /** The method of the order's first payment, as sent; none when the producer sent no payments. */
    public const string PAYMENT_SQL = '(select pos_order_payments.method from pos_order_payments where pos_order_payments.tenant_id = pos_orders.tenant_id and pos_order_payments.pos_order_id = pos_orders.pos_order_id order by pos_order_payments.position limit 1)';

    /** Each of the order's payment methods once, in the order they were paid, comma-separated. */
    public const string PAYMENTS_SQL = "(select string_agg(paid.method, ',' order by paid.first) from (select pos_order_payments.method, min(pos_order_payments.position) as first from pos_order_payments where pos_order_payments.tenant_id = pos_orders.tenant_id and pos_order_payments.pos_order_id = pos_orders.pos_order_id group by pos_order_payments.method) as paid)";

    /** What the order came to after refunds, as Sales counts it: nothing for a voided order. */
    public const string NET_SQL = '(case when pos_orders.voided_at is null then greatest(pos_orders.collected - pos_orders.refunded, 0) else 0 end)';

    /**
     * The order's status: voided, refunded in full, refunded in part, or completed.
     */
    public const string STATUS_SQL = <<<'SQL'
        (case
            when pos_orders.voided_at is not null then 'voided'
            when pos_orders.collected > 0 and pos_orders.refunded >= pos_orders.collected then 'refunded'
            when pos_orders.refunded > 0 then 'partly_refunded'
            else 'completed'
        end)
        SQL;

    public function sql(): string
    {
        return match ($this) {
            self::Order => 'pos_orders.pos_order_id',
            self::Date => 'pos_orders.business_date',
            self::Time => "(pos_orders.completed_at at time zone 'Asia/Kuala_Lumpur')::time",
            self::DayPart => DayPart::sql('pos_orders.completed_at'),
            self::Outlet => 'pos_orders.outlet_id',
            self::Channel => 'pos_orders.channel',
            self::OrderType => 'pos_orders.order_type',
            self::Status => self::STATUS_SQL,
            self::Payment => self::PAYMENT_SQL,
            self::Member => self::MEMBER_CODE_SQL,
            self::Customer => "(case when pos_orders.member_id is null then 'walk_in' else 'member' end)",
            self::Tier => 'pos_orders.tier',
            self::Items => 'pos_orders.items',
            self::Gross => 'pos_orders.gross',
            self::PromotionDiscount => 'pos_orders.promotion_discount',
            self::VoucherDiscount => 'pos_orders.voucher_discount',
            self::ServiceCharge => 'pos_orders.service_charge',
            self::Tax => 'pos_orders.tax',
            self::Total => 'pos_orders.collected',
            self::Refunded => 'pos_orders.refunded',
            self::Net => self::NET_SQL,
            self::Points => 'pos_orders.points_earned',
            self::PointsSpent => 'pos_orders.points_spent',
            self::PointsExpire => 'pos_orders.points_expire_on',
            self::CapturedOffline => 'pos_orders.captured_offline',
        };
    }

    /**
     * How the column filters; null when it does not (the time of day is filtered through its Day Part).
     */
    public function filter(): ?OrderFilterKind
    {
        return match ($this) {
            self::Order => OrderFilterKind::Contains,
            self::Date, self::PointsExpire => OrderFilterKind::Dates,
            self::Time, self::Customer => null,
            self::DayPart, self::Outlet, self::Channel, self::OrderType, self::Status, self::Tier, self::CapturedOffline, self::Payment => OrderFilterKind::OneOf,
            self::Member => OrderFilterKind::Member,
            self::Items, self::Points, self::PointsSpent => OrderFilterKind::Count,
            self::Gross, self::PromotionDiscount, self::VoucherDiscount, self::ServiceCharge, self::Tax, self::Total, self::Refunded, self::Net => OrderFilterKind::Money,
        };
    }

    /**
     * What it sorts on: the business date sorts by the time too, so an order's place is the same either way.
     *
     * @return list<string>
     */
    public function sortSql(): array
    {
        return match ($this) {
            self::Date => ['pos_orders.business_date', 'pos_orders.completed_at'],
            // By the number, so CUS-1000000 follows CUS-999999.
            self::Member => ['(select members.number from members where members.id = pos_orders.member_id)'],
            // The Malaysian time of day counted from 07:00, when breakfast starts (`time - interval` wraps at
            // midnight): breakfast to supper, as DayPart::sql() splits the day, and by the time within each. Cheaper
            // than the Day Part itself, row by row (D12).
            self::DayPart => ["((pos_orders.completed_at at time zone 'Asia/Kuala_Lumpur')::time - interval '7 hours')"],
            default => [$this->sql()],
        };
    }

    /**
     * Whether it can be empty, and so sorts its empty cells last whichever way it sorts. A column that cannot is
     * sorted plainly, so the database can read it in an index's order (D12).
     */
    public function nullable(): bool
    {
        return in_array($this, [self::Member, self::Tier, self::Items, self::ServiceCharge, self::Tax, self::PointsExpire, self::Payment], true);
    }
}
