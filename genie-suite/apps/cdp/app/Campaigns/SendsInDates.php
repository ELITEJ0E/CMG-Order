<?php

namespace App\Campaigns;

use Closure;

/**
 * What Campaign Performance read for some dates (K9): the sends that went out in them and the Members first messaged
 * in them, as parts that add up, each with its day, its Campaign (`c12`) or Automation (`a3`), a Campaign's send and
 * the channel that first reached its Members; and, for the Campaign sends, what each channel brought in and cost.
 */
final readonly class SendsInDates
{
    /**
     * @param  list<array{day: string, key: string, broadcastId: int|null, channel: string|null, totals: CampaignTotals}>  $parts
     * @param  array<string, array{sales: int, discount: int, sent: int, messaging: float}>  $channels  the Campaign sends' money and messages by channel
     * @param  array<string, OutreachFacts>  $outreach  what each Campaign or Automation in the parts is, by key
     */
    public function __construct(
        public array $parts,
        public array $channels,
        public array $outreach,
    ) {}

    public function total(): CampaignTotals
    {
        return CampaignTotals::sum(array_column($this->parts, 'totals'));
    }

    /**
     * The parts summed by a key; a part keyed null is left out.
     *
     * @param  Closure(array{day: string, key: string, broadcastId: int|null, channel: string|null, totals: CampaignTotals}): (string|null)  $keyOf
     * @return array<string, CampaignTotals>
     */
    public function by(Closure $keyOf): array
    {
        $sums = [];

        foreach ($this->parts as $part) {
            $key = $keyOf($part);

            if ($key !== null) {
                $sums[$key] = isset($sums[$key]) ? $sums[$key]->plus($part['totals']) : $part['totals'];
            }
        }

        return $sums;
    }

    /**
     * @return array<string, CampaignTotals> keyed `Y-m-d`
     */
    public function byDay(): array
    {
        return $this->by(fn (array $part): string => $part['day']);
    }

    /**
     * One Campaign's or Automation's parts alone.
     */
    public function only(string $key): self
    {
        return new self(array_values(array_filter($this->parts, fn (array $part): bool => $part['key'] === $key)), [], $this->outreach);
    }

    /**
     * By the channel that first reached each Member (`campaign-trends.js` Broadcast Channels): the Campaign sends' Members
     * by it, with the sales, discount and messaging of their messages on it; then `offer`, what the Campaign sends brought
     * in and cost with no message (orders credited by their Voucher copy alone, points given); then `automations`, the
     * Automations' whole, which the prototype keeps as one row. The rows add up to the whole.
     *
     * @return array<string, CampaignTotals>
     */
    public function byChannel(): array
    {
        $campaigns = array_filter($this->parts, fn (array $part): bool => $part['key'][0] === 'c');
        $rows = [];

        foreach ($campaigns as $part) {
            if ($part['channel'] !== null) {
                $rows[$part['channel']] = isset($rows[$part['channel']]) ? $rows[$part['channel']]->plus($part['totals']) : $part['totals'];
            }
        }

        $money = new CampaignTotals;

        foreach ($this->channels as $channel => $figures) {
            $own = new CampaignTotals(sales: $figures['sales'], discount: $figures['discount'], messaging: $figures['messaging']);
            $rows[$channel] = isset($rows[$channel]) ? $rows[$channel]->plus($own) : $own;
            $money = $money->plus($own);
        }

        $whole = CampaignTotals::sum(array_column(array_filter($campaigns, fn (array $part): bool => $part['channel'] === null), 'totals'));
        $rows['offer'] = new CampaignTotals(
            sales: $whole->sales - $money->sales,
            discount: $whole->discount - $money->discount,
            messaging: max(0.0, $whole->messaging - $money->messaging),
            points: $whole->points,
        );
        $rows['automations'] = CampaignTotals::sum(array_column(array_filter($this->parts, fn (array $part): bool => $part['key'][0] === 'a'), 'totals'));

        return $rows;
    }
}
