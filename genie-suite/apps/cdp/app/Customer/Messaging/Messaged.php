<?php

namespace App\Customer\Messaging;

use App\Customer\CustomerDatabase;
use App\Customer\Orders\PosOrder;
use App\Customer\Vouchers\MemberVoucher;
use App\Tenancy\CurrentTenant;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;

/**
 * Whom Broadcasts reached (K2d): a Member is *messaged* once any channel's Delivery to them was sent (a WhatsApp or an
 * SMS sent or delivered, a push sent), however many channels were tried. What the 14-day overlap skip and Follow Up
 * read; tests are not Broadcasts, so never counted.
 */
final readonly class Messaged
{
    /** The tables of each channel: its messages, its Deliveries, and the statuses that mean it went out. */
    private const array CHANNELS = [
        ['sms_messages', 'sms_deliveries', 'sms_message_id', ['sent', 'delivered']],
        ['push_messages', 'push_deliveries', 'push_message_id', ['sent']],
        ['whatsapp_messages', 'whatsapp_deliveries', 'whatsapp_message_id', ['sent', 'delivered']],
    ];

    /**
     * The Members, of those given, these Broadcasts messaged since a time.
     *
     * @param  list<int>  $broadcastIds
     * @param  list<string>|null  $among  null for every Member
     * @return list<string>
     */
    public function members(array $broadcastIds, ?CarbonInterface $since = null, ?array $among = null): array
    {
        if ($broadcastIds === [] || $among === []) {
            return [];
        }

        $found = [];

        foreach ($among === null ? [null] : array_chunk(array_values(array_unique($among)), 5000) as $chunk) {
            $query = null;

            foreach (self::CHANNELS as [$messages, $deliveries, $key, $statuses]) {
                $one = CustomerDatabase::connection()->table($deliveries)
                    ->join($messages, "{$messages}.id", '=', "{$deliveries}.{$key}")
                    ->where("{$messages}.tenant_id", app(CurrentTenant::class)->id())
                    ->whereIn("{$messages}.broadcast_id", $broadcastIds)
                    ->whereIn("{$deliveries}.status", $statuses)
                    ->when($since !== null, fn (Builder $query) => $query->where("{$deliveries}.sent_at", '>=', $since))
                    ->when($chunk !== null, fn (Builder $query) => $query->whereIn("{$deliveries}.member_id", $chunk))
                    ->select("{$deliveries}.member_id");
                $query = $query === null ? $one : $query->union($one);
            }

            array_push($found, ...$query->pluck('member_id')->all());
        }

        sort($found);

        return array_values(array_unique($found));
    }

    /**
     * Of these Members, those with no order since a time: what Follow Up's *have not ordered* leaves (K2d).
     *
     * @param  list<string>  $memberIds
     * @return list<string>
     */
    public function notOrderedSince(array $memberIds, CarbonInterface $since): array
    {
        $ordered = [];

        foreach (array_chunk($memberIds, 5000) as $chunk) {
            array_push($ordered, ...PosOrder::query()->whereIn('member_id', $chunk)->whereNull('voided_at')
                ->where('completed_at', '>=', $since)->distinct()->pluck('member_id')->all());
        }

        return array_values(array_diff($memberIds, $ordered));
    }

    /**
     * Of these Members, those who have not used the copy these Offer Issues put in their Wallet: what Follow Up's
     * *have not used the Voucher* leaves (K2d). A Member never given a copy has not used one.
     *
     * @param  list<string>  $memberIds
     * @param  list<int>  $offerIssueIds
     * @return list<string>
     */
    public function notUsed(array $memberIds, array $offerIssueIds): array
    {
        $used = [];

        foreach (array_chunk($memberIds, 5000) as $chunk) {
            array_push($used, ...MemberVoucher::query()->whereIn('member_id', $chunk)->whereIn('offer_issue_id', $offerIssueIds)
                ->whereNotNull('used_at')->distinct()->pluck('member_id')->all());
        }

        return array_values(array_diff($memberIds, $used));
    }
}
