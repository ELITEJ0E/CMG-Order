<?php

namespace App\Customer;

use App\Customer\Loyalty\ProgrammeVersion;
use App\Customer\Members\Member;
use App\Customer\Members\MemberColumn;
use App\Customer\Members\MemberListQuery;
use App\Customer\Orders\PosOrder;
use App\Customer\Vouchers\Voucher;
use Illuminate\Database\Eloquent\Builder;

/**
 * The Customer API's records the top bar's search finds (CDP prototype v1.1 `searchResults`): Members, orders and
 * Vouchers, the current Tenant's only. One of the Customer API's read classes, for Home's search alone. Each finds at
 * most `$limit` and counts them all, for the palette's "Members (5 of 1,204)".
 */
final class CustomerSearch
{
    /**
     * Members as All Members' search finds them: by Member ID, mobile number, name or email. An anonymised Member is
     * left out, as All Members leaves them out but on its Closed tab. Their tier is the one they are on now (the first
     * when none is recorded), and their Lifecycle Stage today's.
     *
     * @return array{total: int, items: list<array{id: string, name: string|null, phone: string, tier: string|null, stage: string}>}
     */
    public function members(string $words, int $limit): array
    {
        $found = Member::query()->where(fn (Builder $members) => MemberListQuery::search($members, $words));
        $tiers = ProgrammeVersion::current()->tierList();
        $names = collect($tiers)->mapWithKeys(fn ($tier): array => [$tier->code => $tier->name]);
        $first = $tiers[0]->name ?? null;
        $stage = MemberColumn::Stage->sql(BusinessDay::today());

        $items = (clone $found)
            ->leftJoin('member_rhythms', 'member_rhythms.member_id', '=', 'members.id')
            ->leftJoin('member_points', fn ($join) => $join->on('member_points.tenant_id', '=', 'members.tenant_id')->on('member_points.member_id', '=', 'members.id'))
            ->orderByRaw(MemberColumn::NAME_SQL)->orderBy('members.id')
            ->limit($limit)
            ->select(['members.id', 'members.first_name', 'members.last_name', 'members.phone', 'member_points.tier as tier_code'])
            ->selectRaw("{$stage} as stage")
            ->get()
            ->map(fn (Member $member): array => [
                'id' => $member->id,
                'name' => $member->name,
                'phone' => $member->phone,
                'tier' => $member->getAttribute('tier_code') === null ? $first : ($names[$member->getAttribute('tier_code')] ?? null),
                'stage' => (string) $member->getAttribute('stage'),
            ]);

        return ['total' => $found->count(), 'items' => $items->all()];
    }

    /**
     * Orders by their number: part of one, so a cashier's receipt finds its order. Only words with a digit in them
     * look for one, since every order number has digits. The latest first.
     *
     * @return array{total: int, items: list<array{id: int, order: string, date: string, outlet: string, total: int, currency: string, member: string|null}>}
     */
    public function orders(string $words, int $limit): array
    {
        if (preg_match('/\d/', $words) !== 1) {
            return ['total' => 0, 'items' => []];
        }

        $found = PosOrder::query()->where('pos_order_id', 'ilike', '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $words).'%');

        $items = (clone $found)
            // An anonymised Member's orders still name them by their Member ID, as All Transactions does.
            ->with(['member' => fn ($member) => $member->withTrashed()->select(['id', 'code'])])
            ->orderByDesc('completed_at')->orderByDesc('id')
            ->limit($limit)
            ->get(['id', 'pos_order_id', 'member_id', 'business_date', 'outlet_id', 'collected', 'currency'])
            ->map(fn (PosOrder $order): array => [
                'id' => $order->id,
                'order' => $order->pos_order_id,
                'date' => $order->business_date->toDateString(),
                'outlet' => $order->outlet_id,
                'total' => $order->collected,
                'currency' => $order->currency,
                'member' => $order->member?->code,
            ]);

        return ['total' => $found->count(), 'items' => $items->all()];
    }

    /**
     * Vouchers by name, drafts and ended ones too: each has its page.
     *
     * @return array{total: int, items: list<array{id: int, name: string, kind: string, status: string}>}
     */
    public function vouchers(string $words, int $limit): array
    {
        $found = Voucher::query()->where('name', 'ilike', '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $words).'%');

        $items = (clone $found)
            ->orderBy('name')->orderBy('id')
            ->limit($limit)
            ->get(['id', 'name', 'kind', 'status'])
            ->map(fn (Voucher $voucher): array => [
                'id' => $voucher->id,
                // A draft not named yet, as its page names it.
                'name' => $voucher->name === '' ? __('Untitled draft') : $voucher->name,
                'kind' => $voucher->kind->value,
                'status' => $voucher->status->value,
            ]);

        return ['total' => $found->count(), 'items' => $items->all()];
    }
}
