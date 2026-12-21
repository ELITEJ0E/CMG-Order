<?php

namespace App\Customer\Vouchers;

use Carbon\CarbonImmutable;

/**
 * The Customer API's Vouchers as Home shows them (HITL 3 group A, A5): over days for Coming Up, the Calendar and the
 * top bar's notifications, by ID for Jump Back In, and near their cap for the notifications.
 */
final class HomeVouchers
{
    /**
     * Each Voucher that can be issued or used in some of the days asked for, with its first and last day (CDP hi-fi
     * `calendar-kit.js`); a Direct to Wallet one that lasts until paused (ADR-049) runs to the last day asked for. A
     * draft is not going to run until staff create it (ADR-041 §3), and an ended one is done, so neither shows.
     *
     * @return list<array{id: int, name: string, from: string, until: string}>
     */
    public function between(CarbonImmutable $from, CarbonImmutable $to): array
    {
        return Voucher::query()
            ->whereIn('status', [VoucherStatus::Active, VoucherStatus::Paused])
            ->whereNull('ended_at')
            ->whereDate('valid_from', '<=', $to->toDateString())
            ->where(fn ($days) => $days->whereNull('valid_until')->orWhereDate('valid_until', '>=', $from->toDateString()))
            ->orderBy('valid_from')->orderBy('id')
            ->get(['id', 'name', 'valid_from', 'valid_until'])
            ->map(fn (Voucher $voucher): array => [
                'id' => $voucher->id,
                'name' => $voucher->name,
                'from' => $voucher->valid_from->toDateString(),
                'until' => $voucher->valid_until?->toDateString() ?? $to->toDateString(),
            ])
            ->all();
    }

    /**
     * Each Voucher still running whose copies given to Members have reached the share of its total cap asked for
     * (CDP prototype v1.1 `notes()`, "Voucher near its cap"): its cap counts the copies issued, test copies left out
     * (HITL 63). A draft gives none yet, and an ended one no more.
     *
     * @return list<array{id: int, name: string, issued: int, cap: int}>
     */
    public function nearCap(float $share): array
    {
        return Voucher::query()
            ->whereIn('status', [VoucherStatus::Active, VoucherStatus::Paused])
            ->whereNull('ended_at')
            ->whereNotNull('cap_total')
            ->where('cap_total', '>', 0)
            ->withCount('copies')
            ->orderBy('name')->orderBy('id')
            ->get(['id', 'name', 'cap_total'])
            ->filter(fn (Voucher $voucher): bool => (int) $voucher->getAttribute('copies_count') >= $voucher->cap_total * $share)
            ->map(fn (Voucher $voucher): array => [
                'id' => $voucher->id,
                'name' => $voucher->name,
                'issued' => (int) $voucher->getAttribute('copies_count'),
                'cap' => (int) $voucher->cap_total,
            ])
            ->values()
            ->all();
    }

    /**
     * The Vouchers asked for that still exist, by ID, each with its name as it is now and whether it is a draft.
     *
     * @param  list<int>  $ids
     * @return array<int, array{name: string, draft: bool}>
     */
    public function named(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return Voucher::query()->whereKey($ids)->get(['id', 'name', 'status'])
            ->mapWithKeys(fn (Voucher $voucher): array => [$voucher->id => [
                // A draft not named yet, as its page names it.
                'name' => $voucher->name === '' ? __('Untitled draft') : $voucher->name,
                'draft' => $voucher->status === VoucherStatus::Draft,
            ]])
            ->all();
    }
}
