<?php

namespace App\Customer\Loyalty;

use App\Customer\BusinessDay;
use App\Customer\Members\Member;
use App\Customer\Orders\PosOrder;
use Carbon\CarbonImmutable;

/**
 * Points taken off bills, as the Points Ledger records them (CDP v1.1 gaps W10; prototype v1.1 `points-used.html`
 * `cashUses`, Recent Uses): a `redeem` entry with no Voucher copy, which a Reward's exchange would have.
 */
final class CashUses
{
    /**
     * The latest uses within the business days, newest first, each as it was recorded. A Member's name and mobile
     * number only with `$personal`; everyone reads their Member ID, and only `$personal` opens their page.
     *
     * @return list<array{id: int, code: string, name: string|null, phone: string|null, href: string|null, date: string, channel: string|null, points: int}>
     */
    public function latest(CarbonImmutable $from, CarbonImmutable $to, bool $personal, int $limit): array
    {
        $zone = BusinessDay::TIMEZONE;
        $entries = PointEntry::query()
            ->where('kind', PointKind::Redeem)
            ->whereNull('member_voucher_id')
            // The business days' bounds in Kuala Lumpur, as UTC instants: the column is compared as written.
            ->where('recorded_at', '>=', CarbonImmutable::parse($from->toDateString(), $zone)->utc())
            ->where('recorded_at', '<', CarbonImmutable::parse($to->toDateString(), $zone)->addDay()->utc())
            ->orderByDesc('recorded_at')->orderByDesc('id')
            ->limit($limit)
            ->get();
        $members = Member::withTrashed()->whereKey($entries->pluck('member_id')->unique()->all())->get()->keyBy('id');
        $channels = PosOrder::query()->whereIn('pos_order_id', $entries->pluck('pos_order_id')->filter()->unique()->all())->pluck('channel', 'pos_order_id');

        return $entries->map(function (PointEntry $entry) use ($members, $channels, $personal): array {
            $member = $members->get($entry->member_id);

            return [
                'id' => $entry->id,
                'code' => $member->code ?? '',
                'name' => $personal ? $member?->name : null,
                'phone' => $personal ? $member?->phone : null,
                'href' => $personal && $member !== null && ! $member->trashed() ? "/members/{$member->id}" : null,
                'date' => BusinessDay::on($entry->recorded_at)->toDateString(),
                'channel' => $entry->pos_order_id === null ? null : $channels->get($entry->pos_order_id),
                'points' => -$entry->points,
            ];
        })->values()->all();
    }
}
