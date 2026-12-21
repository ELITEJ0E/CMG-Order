<?php

namespace App\Campaigns;

/**
 * What a Campaign, or an Automation over some runs, earned and cost (slice 11, D4–D8), in sen, from
 * `cdp_campaign_results`: the orders credited to it by ADR-045 (the latest message in the 14 days before each, else the
 * Voucher copy it used), and its messages' cost on every channel. It is what was spent after its messages, not what
 * the Campaign caused (ADR-020).
 *
 * Points it gave are valued at the programme's redemption rate as it is now, as the loyalty analytics value them
 * (slice 13g, D19), so the caller passes what a point is worth. A profile offer buys data, not sales: it has a cost
 * per completion, never an ROI. The mart's food cost and gross profit are not read: no page shows them since the
 * Results Settings page was retired (K10, HITL 103).
 */
final readonly class CampaignResult
{
    /**
     * @param  string|null  $offer  `voucher` or `profile`; null for none, or for runs whose offers differ
     * @param  float  $messagingCost  with fractions of a sen
     * @param  int  $membersReached  a Voucher's copies issued, or the Members a profile offer reached
     * @param  int  $completed  a profile offer's Members who earned its points
     */
    public function __construct(
        public ?string $offer,
        public int $vouchersIssued,
        public int $orders,
        public int $sales,
        public int $voucherDiscount,
        public float $messagingCost,
        public int $membersReached,
        public int $alreadyComplete,
        public int $completed,
        public int $pointsGiven,
        public int $cashVoucherPaid = 0,
    ) {}

    /**
     * A row of the mart, or of its sums: Postgres returns sums of bigints and numerics as strings.
     */
    public static function fromRow(object $row): self
    {
        return new self(
            offer: $row->offer,
            vouchersIssued: (int) $row->vouchers_issued,
            orders: (int) $row->orders,
            sales: (int) $row->sales,
            voucherDiscount: (int) $row->voucher_discount,
            messagingCost: (float) $row->messaging_cost,
            membersReached: (int) $row->members_reached,
            alreadyComplete: (int) $row->already_complete,
            completed: (int) $row->completed,
            pointsGiven: (int) $row->points_given,
            cashVoucherPaid: (int) ($row->cash_voucher_paid ?? 0),
        );
    }

    /**
     * What the points it gave are worth, in sen.
     *
     * @param  float  $senPerPoint  a point's worth at the programme's redemption rate
     */
    public function pointsCost(float $senPerPoint): float
    {
        return $this->pointsGiven * $senPerPoint;
    }

    /**
     * What it cost: the Voucher discount given, what its cash vouchers paid (ADR-041), the points given, the messages
     * sent, and any cost paid up front (a self-promote Campaign's Promotion Spend), in sen.
     */
    public function cost(float $senPerPoint, int $upfrontCost = 0): float
    {
        return $this->voucherDiscount + $this->cashVoucherPaid + $this->pointsCost($senPerPoint) + $this->messagingCost + $upfrontCost;
    }

    /**
     * Overall ROI (HITL 93): what came back for each unit of cost, after taking the cost off, as a fraction: 1.5 is
     * 150%. The sales are before the Voucher discount, which is a cost; a cash voucher is a cost too, but paid part of
     * the bill, so it was never off the sales (ADR-041). Null with nothing spent, or for a profile offer (D19).
     */
    public function roi(float $senPerPoint, int $upfrontCost = 0): ?float
    {
        return $this->offer === 'profile' ? null : self::returnOn($this->sales, $this->cost($senPerPoint, $upfrontCost));
    }

    /**
     * (sales − cost) ÷ cost, the one ROI formula every Campaign figure uses (HITL 93), and Messaging ROI and Voucher
     * ROI on a part of the cost; null with no cost.
     */
    public static function returnOn(float $sales, float $cost): ?float
    {
        return $cost > 0 ? ($sales - $cost) / $cost : null;
    }

    /**
     * A profile offer's Members who earned its points, of those it reached, as a fraction; null when it reached none.
     */
    public function completionRate(): ?float
    {
        return $this->membersReached > 0 ? $this->completed / $this->membersReached : null;
    }

    /**
     * What each completed profile cost, in sen; null before the first.
     */
    public function costPerCompletion(float $senPerPoint): ?float
    {
        return $this->completed > 0 ? $this->cost($senPerPoint) / $this->completed : null;
    }

    /**
     * @param  int  $upfrontCost  a self-promote Campaign's Promotion Spend, in sen: in its cost and ROI
     * @return array<string, mixed>
     */
    public function toArray(float $senPerPoint, int $upfrontCost = 0): array
    {
        return [
            'offer' => $this->offer,
            'vouchers_issued' => $this->vouchersIssued,
            'orders' => $this->orders,
            'sales' => $this->sales,
            'voucher_discount' => $this->voucherDiscount,
            'cash_voucher_paid' => $this->cashVoucherPaid,
            // Rounded to the sen where it is shown (D7).
            'messaging_cost' => (int) round($this->messagingCost),
            'members_reached' => $this->membersReached,
            'already_complete' => $this->alreadyComplete,
            'completed' => $this->completed,
            'completion_rate' => $this->completionRate(),
            'points_given' => $this->pointsGiven,
            'points_cost' => (int) round($this->pointsCost($senPerPoint)),
            'cost' => (int) round($this->cost($senPerPoint, $upfrontCost)),
            'cost_per_completion' => ($perCompletion = $this->costPerCompletion($senPerPoint)) === null ? null : (int) round($perCompletion),
            'roi' => $this->roi($senPerPoint, $upfrontCost),
        ];
    }
}
