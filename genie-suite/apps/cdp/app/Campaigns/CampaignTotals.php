<?php

namespace App\Campaigns;

/**
 * Campaign Performance's figures over some sends (CDP prototype v1.1 `campaign-performance.html`, CPERF in
 * `cards-campaigns.js`; K9): sums that add up across sends, days and parts, and the figures made from them. Money in
 * sen.
 *
 * - Members Messaged: each Campaign's or Automation's Members, once, on the day it first messaged them.
 * - Response Rate: of them, those who ordered after (Ordered After) over those messaged, leaving out what asks for no
 *   order (an announcement, a profile offer): `asked` and `ordered` count only the rest.
 * - Attributable Sales: the orders credited to the sends, before the Voucher discount (HITL 93).
 * - Total Cost: the Voucher discount (with what cash vouchers paid, ADR-041), messaging, and points at their cash value.
 * - Overall ROI, Messaging ROI and Voucher ROI: CampaignResult::returnOn on the whole cost or a part of it.
 */
final readonly class CampaignTotals
{
    /**
     * @param  int  $sends  Campaign Broadcasts and Automation runs that went out
     * @param  int  $asked  Members messaged by what asks for an order
     * @param  int  $ordered  of $asked, those who ordered after
     * @param  int  $discount  the Voucher discount and what cash vouchers paid
     * @param  float  $messaging  with fractions of a sen
     * @param  float  $points  the points given, at their cash value
     */
    public function __construct(
        public int $sends = 0,
        public int $messaged = 0,
        public int $asked = 0,
        public int $ordered = 0,
        public int $optOuts = 0,
        public int $sales = 0,
        public int $discount = 0,
        public float $messaging = 0.0,
        public float $points = 0.0,
    ) {}

    public function plus(self $other): self
    {
        return new self(
            $this->sends + $other->sends,
            $this->messaged + $other->messaged,
            $this->asked + $other->asked,
            $this->ordered + $other->ordered,
            $this->optOuts + $other->optOuts,
            $this->sales + $other->sales,
            $this->discount + $other->discount,
            $this->messaging + $other->messaging,
            $this->points + $other->points,
        );
    }

    /**
     * @param  iterable<self>  $totals
     */
    public static function sum(iterable $totals): self
    {
        $sum = new self;

        foreach ($totals as $total) {
            $sum = $sum->plus($total);
        }

        return $sum;
    }

    /**
     * Nothing went out and nobody was messaged: the dates have nothing to show.
     */
    public function isEmpty(): bool
    {
        return $this->sends === 0 && $this->messaged === 0;
    }

    public function cost(): float
    {
        return $this->discount + $this->messaging + $this->points;
    }

    public function rate(): ?float
    {
        return $this->asked === 0 ? null : $this->ordered / $this->asked;
    }

    public function roi(): ?float
    {
        return CampaignResult::returnOn($this->sales, $this->cost());
    }

    /**
     * On messaging alone; none without sales (`campaign-trends.js`).
     */
    public function messagingRoi(): ?float
    {
        return $this->sales > 0 ? CampaignResult::returnOn($this->sales, $this->messaging) : null;
    }

    /**
     * On the Voucher discount alone; none without sales.
     */
    public function voucherRoi(): ?float
    {
        return $this->sales > 0 ? CampaignResult::returnOn($this->sales, $this->discount) : null;
    }

    /**
     * The sums, money rounded to the sen, and the figures made from them.
     *
     * @return array{sends: int, messaged: int, asked: int, ordered: int, optOuts: int, rate: float|null, sales: int, discount: int, messaging: int, points: int, cost: int, roi: float|null, messagingRoi: float|null, voucherRoi: float|null}
     */
    public function toArray(): array
    {
        return [
            'sends' => $this->sends,
            'messaged' => $this->messaged,
            'asked' => $this->asked,
            'ordered' => $this->ordered,
            'optOuts' => $this->optOuts,
            'rate' => $this->rate(),
            'sales' => $this->sales,
            'discount' => $this->discount,
            'messaging' => (int) round($this->messaging),
            'points' => (int) round($this->points),
            'cost' => (int) round($this->cost()),
            'roi' => $this->roi(),
            'messagingRoi' => $this->messagingRoi(),
            'voucherRoi' => $this->voucherRoi(),
        ];
    }
}
