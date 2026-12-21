<?php

namespace App\Customer\Vouchers;

use App\Customer\Loyalty\ProgrammeTiers;
use App\Segments\SegmentMembers;

/**
 * Who can use a Voucher (CDP prototype v1.1 `voucher-builder.html`, Who Can Use It): every Member, the Members on some
 * of the programme's tiers, or the Members in some Segments, as they are now. A Member's tier is the one recorded, or
 * the first while none is (ProgrammeTiers); a tier the programme no longer has matches no one. A Segment's Members are
 * those of its last run (SegmentMembers).
 *
 * The CDP checks it when the app holds a copy (VoucherHolds) and lists the Wallet (Wallet), so a Member who has left the
 * tiers or Segments since they were given a copy cannot use it; an issue leaves out the Members outside it, and counts
 * them, as it does those at their per-Member limit (VoucherWallets, ADR-041); and the reward shop shows a Reward whose
 * Voucher the Member cannot use, which they cannot exchange. Test copies (Send to Test Members) skip it.
 */
final readonly class VoucherEligibility
{
    public function __construct(private ProgrammeTiers $tiers, private SegmentMembers $segments) {}

    /**
     * Which of the Members can use the Voucher now, in the order given, and how many cannot.
     *
     * @param  list<string>  $memberIds
     * @return array{0: list<string>, 1: int}
     */
    public function split(Voucher $voucher, array $memberIds): array
    {
        $eligible = match ($voucher->who_can_use ?? WhoCanUse::All) {
            WhoCanUse::All => $memberIds,
            WhoCanUse::Tiers => $this->onTiers($voucher->tier_codes ?? [], $memberIds),
            WhoCanUse::Segments => $this->segments->in(array_map(intval(...), $voucher->segment_ids ?? []), $memberIds),
        };

        return [$eligible, count($memberIds) - count($eligible)];
    }

    /**
     * Whether the Member can use the Voucher now.
     */
    public function allows(Voucher $voucher, string $memberId): bool
    {
        return ($voucher->who_can_use ?? WhoCanUse::All) === WhoCanUse::All || $this->split($voucher, [$memberId])[0] !== [];
    }

    /**
     * Who can use each Voucher, for staff's pages: `all`, or its tiers' or Segments' names, in the order chosen. A tier
     * the programme no longer has is named by its code.
     *
     * @param  iterable<Voucher>  $vouchers
     * @return array<int, array{kind: string, names: list<string>}>
     */
    public function names(iterable $vouchers): array
    {
        $vouchers = collect($vouchers);
        $tierNames = $vouchers->contains(fn (Voucher $voucher): bool => $voucher->who_can_use === WhoCanUse::Tiers)
            ? array_column($this->tiers->current(), 'name', 'code')
            : [];
        $segmentIds = $vouchers->filter(fn (Voucher $voucher): bool => $voucher->who_can_use === WhoCanUse::Segments)
            ->flatMap(fn (Voucher $voucher): array => $voucher->segment_ids ?? [])->map(intval(...))->unique()->values()->all();
        $segmentNames = $this->segments->names($segmentIds);

        return $vouchers->mapWithKeys(fn (Voucher $voucher): array => [$voucher->id => [
            'kind' => ($voucher->who_can_use ?? WhoCanUse::All)->value,
            'names' => match ($voucher->who_can_use ?? WhoCanUse::All) {
                WhoCanUse::All => [],
                WhoCanUse::Tiers => array_map(fn (string $code): string => $tierNames[$code] ?? $code, $voucher->tier_codes ?? []),
                WhoCanUse::Segments => array_map(fn (int|string $id): string => $segmentNames[(int) $id] ?? __('Segment :id', ['id' => $id]), $voucher->segment_ids ?? []),
            },
        ]])->all();
    }

    /**
     * @param  list<string>  $tierCodes
     * @param  list<string>  $memberIds
     * @return list<string>
     */
    private function onTiers(array $tierCodes, array $memberIds): array
    {
        // Only the programme's tiers now: a Member still recorded on a tier it no longer has is on none of them.
        $tierCodes = array_values(array_intersect($tierCodes, array_column($this->tiers->current(), 'code')));

        if ($tierCodes === []) {
            return [];
        }

        $tierOf = $this->tiers->of($memberIds);

        return array_values(array_filter($memberIds, fn (string $id): bool => in_array($tierOf[$id] ?? null, $tierCodes, true)));
    }
}
