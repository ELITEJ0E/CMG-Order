<?php

namespace App\Warehouse;

use App\Tenancy\CurrentTenant;
use App\Tenancy\TenantNotSet;
use Illuminate\Database\Query\Builder;

/**
 * Campaign Performance's sends in some dates (CDP prototype v1.1, CPERF; K9), for the current Tenant only, as of the
 * last Closed Day: each Campaign Broadcast and Automation run that went out in them (`cdp_campaign_results` by
 * `sent_on`), with everything credited to it so far; and the Members each Campaign or Automation first messaged in them
 * (`cdp_campaign_members` by `messaged_on`), as K8c counts an Automation's month. A Campaign's rows keep their send, for
 * its Segment; an Automation's runs are summed by day.
 */
final class CampaignSends
{
    public function __construct(private readonly CurrentTenant $tenant) {}

    /**
     * The sends that went out in the dates, by day, Campaign or Automation and a Campaign's send.
     *
     * @return list<array{day: string, campaignId: int|null, automationId: int|null, broadcastId: int|null, sends: int, sales: int, discount: int, messaging: float, pointsGiven: int}>
     *
     * @throws TenantNotSet
     */
    public function results(string $from, string $to): array
    {
        return $this->scoped(CampaignResults::MART)
            ->whereBetween('sent_on', [$from, $to])
            ->selectRaw(<<<'SQL'
                sent_on as day,
                campaign_id,
                automation_id,
                case when campaign_id is not null then broadcast_id end as broadcast_id,
                count(*) as sends,
                sum(sales) as sales,
                sum(voucher_discount + cash_voucher_paid) as discount,
                sum(messaging_cost) as messaging,
                sum(points_given) as points_given
                SQL)
            ->groupByRaw('1, 2, 3, 4')
            ->get()
            ->map(fn (object $row): array => [
                ...self::keys($row),
                'sends' => (int) $row->sends,
                'sales' => (int) $row->sales,
                'discount' => (int) $row->discount,
                'messaging' => (float) $row->messaging,
                'pointsGiven' => (int) $row->points_given,
            ])->all();
    }

    /**
     * The Members each Campaign or Automation first messaged in the dates, by day, the channel that reached them first
     * and a Campaign's send: of them, those who ordered after and those who opted out.
     *
     * @return list<array{day: string, campaignId: int|null, automationId: int|null, broadcastId: int|null, channel: string, messaged: int, ordered: int, optedOut: int}>
     *
     * @throws TenantNotSet
     */
    public function members(string $from, string $to): array
    {
        return $this->scoped(CampaignFigures::MEMBERS)
            ->whereBetween('messaged_on', [$from, $to])
            ->selectRaw(<<<'SQL'
                messaged_on as day,
                campaign_id,
                automation_id,
                case when campaign_id is not null then broadcast_id end as broadcast_id,
                channel,
                count(*) as messaged,
                count(*) filter (where ordered_after) as ordered,
                count(*) filter (where opted_out) as opted_out
                SQL)
            ->groupByRaw('1, 2, 3, 4, 5')
            ->get()
            ->map(fn (object $row): array => [
                ...self::keys($row),
                'channel' => (string) $row->channel,
                'messaged' => (int) $row->messaged,
                'ordered' => (int) $row->ordered,
                'optedOut' => (int) $row->opted_out,
            ])->all();
    }

    /**
     * The Campaign sends that went out in the dates, by channel: the sales and discount of the orders credited to a
     * message on it, and its messages that went out (sent or delivered) and what they cost. An order credited by its
     * Voucher copy alone has no channel.
     *
     * @return array<string, array{sales: int, discount: int, sent: int, messaging: float}>
     *
     * @throws TenantNotSet
     */
    public function campaignChannels(string $from, string $to): array
    {
        $sends = $this->scoped(CampaignResults::MART)->select('broadcast_id')->whereNotNull('campaign_id')->whereBetween('sent_on', [$from, $to]);
        $channels = [];
        $none = ['sales' => 0, 'discount' => 0, 'sent' => 0, 'messaging' => 0.0];

        $this->scoped(CampaignFigures::ORDERS)->whereNotNull('campaign_id')->whereNotNull('channel')->whereIn('broadcast_id', $sends)
            ->selectRaw('channel, sum(sales) as sales, sum(voucher_discount + cash_voucher_paid) as discount')->groupBy('channel')->get()
            ->each(function (object $row) use (&$channels, $none): void {
                $channels[$row->channel] = [...($channels[$row->channel] ?? $none), 'sales' => (int) $row->sales, 'discount' => (int) $row->discount];
            });
        $this->scoped(CampaignFigures::DELIVERIES)->whereNotNull('campaign_id')->whereIn('broadcast_id', $sends)
            ->selectRaw("channel, coalesce(sum(deliveries) filter (where status in ('sent', 'delivered')), 0) as sent, sum(cost) as messaging")->groupBy('channel')->get()
            ->each(function (object $row) use (&$channels, $none): void {
                $channels[$row->channel] = [...($channels[$row->channel] ?? $none), 'sent' => (int) $row->sent, 'messaging' => (float) $row->messaging];
            });

        return $channels;
    }

    /**
     * @return array{day: string, campaignId: int|null, automationId: int|null, broadcastId: int|null}
     */
    private static function keys(object $row): array
    {
        return [
            'day' => substr((string) $row->day, 0, 10),
            'campaignId' => $row->campaign_id === null ? null : (int) $row->campaign_id,
            'automationId' => $row->automation_id === null ? null : (int) $row->automation_id,
            'broadcastId' => $row->broadcast_id === null ? null : (int) $row->broadcast_id,
        ];
    }

    /**
     * @throws TenantNotSet
     */
    private function scoped(string $mart): Builder
    {
        return WarehouseDatabase::forTenant($mart, $this->tenant->id());
    }
}
