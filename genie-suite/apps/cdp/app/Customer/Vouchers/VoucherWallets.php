<?php

namespace App\Customer\Vouchers;

use App\Customer\CustomerDatabase;
use App\Customer\Members\Member;
use App\Customer\Offers\IssueSource;
use App\Customer\Offers\OfferIssue;
use App\Customer\Offers\OfferKind;
use App\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * The Customer API's Wallets for the rest of the CDP (slice 7, D2): a Campaign's Broadcast or an Automation run whose
 * offer is a Voucher (slice 10) hands Offers its Members' IDs, and this puts a copy in each of their Wallets. The
 * Campaign and Automation forms list the Vouchers it can issue. A Direct to Wallet Voucher is issued by nothing: every
 * eligible Member has it, and its copy is made when the app holds it on an order (`addWalletCopy`, ADR-049).
 */
final readonly class VoucherWallets
{
    public function __construct(private CurrentTenant $tenant, private VoucherCapAlerts $alerts, private VoucherEligibility $eligibility) {}

    /**
     * What staff see of the Voucher before issuing it, or null when the Tenant has no such Voucher.
     *
     * A draft may lack its terms and days (ADR-041 §3): what it has so far, and no days.
     *
     * @return array{id: int, name: string, description: string|null, terms: array<string, mixed>, issuable: bool, kind: string, type: string, validity: string, validDays: int|null, copiesLeft: int|null}|null
     */
    public function voucher(int $voucherId): ?array
    {
        $voucher = Voucher::query()->find($voucherId);

        return $voucher === null ? null : [
            'id' => $voucher->id,
            'name' => $voucher->name,
            'description' => $voucher->description,
            'terms' => $voucher->termsSoFar(),
            'issuable' => $voucher->isIssuable(),
            'kind' => $voucher->kind->value,
            'type' => $voucher->type(),
            'validity' => $voucher->validity->value,
            'validDays' => $voucher->isDraft() ? null : self::validDays($voucher),
            'copiesLeft' => $voucher->copiesLeft(),
        ];
    }

    /**
     * Why the Voucher cannot be issued now, in staff's words (a draft is not created yet, ADR-041 §3), or null when it
     * can.
     */
    public function problem(int $voucherId): ?string
    {
        $voucher = Voucher::query()->find($voucherId);

        if ($voucher !== null && $voucher->isIssuable()) {
            return null;
        }

        return $voucher?->notIssuableReason() ?? __('That Voucher can\'t be given now.');
    }

    /**
     * Puts a copy of the Voucher in each Member's Wallet, whatever copies they hold already (slice 13e, D2), and
     * records the issue. Members who were deleted are left out (slice 14), and so are those who are not among the
     * Members it is for (its tiers or Segments, VoucherEligibility), so none is given a copy they cannot use, and those
     * who have their limit of copies of it already (ADR-041), each counted. From the first issue on, the Voucher's
     * terms are fixed (D9). Issuing again for the same source returns the first issue, and does nothing. `skipped` lists
     * the Members given no copy.
     *
     * The Voucher's total cap: a Campaign's Broadcast issues to all its Members or to none, and is refused when too few
     * copies are left; an Automation run (`$upToCap`) issues while copies are left, and leaves the rest out, counted.
     *
     * A `month_end` copy lasts to the end of the month of the day it is for, when `$occasions` gives one for the Member
     * (a birthday Automation's: the Member's birthday this year), or of the month issued, if that is later.
     *
     * @param  list<string>  $memberIds
     * @param  array<string, string>  $occasions  Member ID => the day the Member's copy is for, `Y-m-d`
     * @return array{issue_id: int, members: int, issued: int, already_held: int, capped: int, at_limit: int, not_eligible: int, skipped: list<string>}
     *
     * @throws CannotIssueVoucher
     */
    public function issue(int $voucherId, array $memberIds, IssueSource $source, bool $upToCap = false, array $occasions = []): array
    {
        $result = $this->issueOnce($voucherId, $memberIds, $source, $upToCap, $occasions);

        // After the issue is committed, so a retry of a failed email cannot issue twice.
        if ($result['new'] && $result['capped'] > 0) {
            $this->alerts->alert(Voucher::query()->findOrFail($voucherId), $source->name, $result['capped']);
        }

        unset($result['new']);

        return $result;
    }

    /**
     * @param  list<string>  $memberIds
     * @param  array<string, string>  $occasions
     * @return array{issue_id: int, members: int, issued: int, already_held: int, capped: int, at_limit: int, not_eligible: int, skipped: list<string>, new: bool}
     *
     * @throws CannotIssueVoucher
     */
    private function issueOnce(int $voucherId, array $memberIds, IssueSource $source, bool $upToCap, array $occasions): array
    {
        return CustomerDatabase::transaction(function () use ($voucherId, $memberIds, $source, $upToCap, $occasions): array {
            // Locked so that it is not ended in the meantime; also serialises two issues for one source, and the
            // issues that count against its cap.
            $voucher = Voucher::query()->lockForUpdate()->find($voucherId) ?? throw new CannotIssueVoucher(__('That Voucher no longer exists.'));
            $memberIds = array_values(array_unique($memberIds));
            $earlier = OfferIssue::query()->where('issue_key', $source->key)->first();

            if ($earlier !== null) {
                return [...self::result($earlier, $memberIds), 'new' => false];
            }

            if (! $voucher->isOpen() || ! $voucher->isGivenOut()) {
                throw new CannotIssueVoucher((string) $voucher->notIssuableReason());
            }

            // Live Members only: a deleted Member may still be in the Segment until the warehouse's next build.
            $live = [];

            foreach (array_chunk($memberIds, 1000) as $chunk) {
                $live = [...$live, ...Member::query()->whereIn('id', $chunk)->orderBy('id')->pluck('id')->all()];
            }

            [$eligible, $notEligible] = $this->eligibility->split($voucher, $live);
            [$eligible, $atLimit] = self::underMemberCap($voucher, $eligible);
            $left = $voucher->copiesLeft();
            $capped = 0;

            if ($left !== null && count($eligible) > $left) {
                if (! $upToCap) {
                    throw new CannotIssueVoucher(__('Only :left copies of that Voucher are left under its cap, and :needed Members would get one.', ['left' => $left, 'needed' => count($eligible)]));
                }

                $capped = count($eligible) - $left;
                $eligible = array_slice($eligible, 0, $left);
            }

            $now = now();
            $issue = OfferIssue::query()->create([
                'offer' => OfferKind::Voucher,
                'voucher_id' => $voucher->id,
                'source' => $source->kind,
                'source_name' => $source->name,
                'issue_key' => $source->key,
                'segment_id' => $source->segmentId,
                'segment_version_id' => $source->segmentVersionId,
                'segment_name' => $source->segmentName,
                'facts_as_of' => $source->factsAsOf?->toDateString(),
                'issued_by' => $source->userId,
                'members' => count($memberIds),
                'issued' => count($eligible),
                'already_held' => 0,
                'capped' => $capped,
                'at_limit' => $atLimit,
                'not_eligible' => $notEligible,
                'issued_at' => $now,
            ]);

            foreach (array_chunk($eligible, 1000) as $chunk) {
                MemberVoucher::query()->insert(array_map(function (string $memberId) use ($voucher, $issue, $now, $occasions): array {
                    [$validFrom, $expiresOn] = $voucher->copyDays($now, isset($occasions[$memberId]) ? CarbonImmutable::parse($occasions[$memberId]) : null);

                    return [
                        'id' => (string) Str::uuid7(),
                        'tenant_id' => $this->tenant->id(),
                        'voucher_id' => $voucher->id,
                        'member_id' => $memberId,
                        'offer_issue_id' => $issue->id,
                        'status' => MemberVoucherStatus::Unused->value,
                        'issued_at' => $now,
                        'valid_from' => $validFrom->toDateString(),
                        'expires_on' => $expiresOn?->toDateString(),
                    ];
                }, $chunk));
            }

            if ($eligible !== []) {
                $voucher->first_issued_at ??= $now;
                $voucher->save();
            }

            return [...self::result($issue, $memberIds), 'new' => true];
        });
    }

    /**
     * Puts one copy of the Voucher in the Member's Wallet, under the source's running issue, created with the first
     * copy: a Reward's exchange (slice 13d, D5) or a promo code collected (ADR-050), whatever copies the Member holds
     * already (slice 13e), within the Voucher's caps (ADR-041), and only to a Member it is for (VoucherEligibility). The
     * caller holds the Voucher locked and has checked it is open.
     *
     * @throws CannotIssueVoucher when the Voucher goes Direct to Wallet (nothing gives it out), is collected by promo code
     *                            and the source is not one of its codes (ADR-050), has no copies left, the Member is
     *                            not among those it is for, or has their limit of it
     */
    public function addCopy(Voucher $voucher, string $memberId, IssueSource $source): MemberVoucher
    {
        if ($voucher->isDirect() || ($voucher->isPromo() && $source->kind !== 'promo_code')) {
            throw new CannotIssueVoucher((string) $voucher->notIssuableReason());
        }

        if ($voucher->copiesLeft() === 0) {
            throw new CannotIssueVoucher(__('That Voucher has no copies left under its cap.'));
        }

        if (! $this->eligibility->allows($voucher, $memberId)) {
            throw new CannotIssueVoucher(__('The Member is not among those who can use that Voucher.'));
        }

        if ($this->atMemberLimit($voucher, $memberId)) {
            throw new CannotIssueVoucher(__('The Member has their limit of copies of that Voucher.'));
        }

        return $this->newCopy($voucher, $memberId, $source);
    }

    /**
     * Makes the Member a copy of a Direct to Wallet Voucher, for the app to hold on an order (VoucherHolds, ADR-049),
     * under the Voucher's one running issue, within its total cap. The caller holds the Voucher locked and has checked it
     * is active, its first day come, and that the Member is among those it is for and may use it now.
     *
     * @throws CannotIssueVoucher when the Voucher has no copies left
     */
    public function addWalletCopy(Voucher $voucher, string $memberId): MemberVoucher
    {
        if ($voucher->copiesLeft() === 0) {
            throw new CannotIssueVoucher(__('That Voucher has no copies left under its cap.'));
        }

        return $this->newCopy($voucher, $memberId, IssueSource::wallet($voucher->id));
    }

    /**
     * One copy, under the source's running issue, created with its first copy.
     */
    private function newCopy(Voucher $voucher, string $memberId, IssueSource $source): MemberVoucher
    {
        $now = now();
        $issue = OfferIssue::query()->firstOrCreate(['issue_key' => $source->key], [
            'offer' => OfferKind::Voucher,
            'voucher_id' => $voucher->id,
            'source' => $source->kind,
            'source_name' => $source->name,
            'members' => 0,
            'issued' => 0,
            'already_held' => 0,
            'issued_at' => $now,
        ]);
        // The Members it reached, each once, however many copies of it they are given (a direct Voucher's second copy).
        $reached = $issue->wasRecentlyCreated || ! MemberVoucher::query()->where('offer_issue_id', $issue->id)->where('member_id', $memberId)->exists();
        $issue->forceFill(['source_name' => $source->name, 'members' => $issue->members + ($reached ? 1 : 0), 'issued' => $issue->issued + 1])->save();
        $voucher->first_issued_at ??= $now;
        $voucher->save();
        [$validFrom, $expiresOn] = $voucher->copyDays($now);

        return MemberVoucher::query()->create([
            'voucher_id' => $voucher->id,
            'member_id' => $memberId,
            'offer_issue_id' => $issue->id,
            'status' => MemberVoucherStatus::Unused,
            'issued_at' => $now,
            'valid_from' => $validFrom->toDateString(),
            'expires_on' => $expiresOn?->toDateString(),
        ]);
    }

    /**
     * Whether the Member has their limit of copies of the Voucher already, however they got them (ADR-041): a promo
     * code's collect refuses them before `addCopy` would, to say which limit (ADR-050).
     */
    public function atMemberLimit(Voucher $voucher, string $memberId): bool
    {
        return self::underMemberCap($voucher, [$memberId])[0] === [];
    }

    /**
     * The Members who may be given another copy of the Voucher, in the order given, and how many have their limit of
     * copies of it already, however they got them (ADR-041).
     *
     * @param  list<string>  $memberIds
     * @return array{0: list<string>, 1: int}
     */
    private static function underMemberCap(Voucher $voucher, array $memberIds): array
    {
        if ($voucher->cap_per_member === null || $memberIds === []) {
            return [$memberIds, 0];
        }

        $full = [];

        foreach (array_chunk($memberIds, 1000) as $chunk) {
            $full += MemberVoucher::query()
                ->where('voucher_id', $voucher->id)
                ->where('test', false)
                ->whereIn('member_id', $chunk)
                ->groupBy('member_id')
                ->havingRaw('count(*) >= ?', [$voucher->cap_per_member])
                ->pluck('member_id')
                ->flip()
                ->all();
        }

        return [array_values(array_filter($memberIds, fn (string $id): bool => ! isset($full[$id]))), count($full)];
    }

    /**
     * The names of these Vouchers, keyed by ID, for a list that names each record's Voucher (K7).
     *
     * @param  list<int>  $voucherIds
     * @return array<int, string>
     */
    public function names(array $voucherIds): array
    {
        return $voucherIds === [] ? [] : Voucher::query()->whereIn('id', array_values(array_unique($voucherIds)))->pluck('name', 'id')->all();
    }

    /**
     * The Tenant's Vouchers that can be issued now, for a Campaign or an Automation to choose from, each with its kind,
     * its validity and how many days a copy given today lasts (the builders' Voucher hint, W12): a month-end one's hint
     * says so in place of the days, as a birthday Automation's copy lasts to the birthday month (ADR-041 §5).
     *
     * @return list<array{id: int, name: string, type: string, validity: string, validDays: int}>
     */
    public function issuable(): array
    {
        return Voucher::query()->live()->where('status', VoucherStatus::Active)->orderByRaw('lower(name)')->get()
            ->filter(fn (Voucher $voucher): bool => $voucher->isIssuable())
            // Only a direct Voucher lasts until paused, so each one here has a last day.
            ->map(fn (Voucher $voucher): array => ['id' => $voucher->id, 'name' => $voucher->name, 'type' => $voucher->type(), 'validity' => $voucher->validity->value, 'validDays' => (int) self::validDays($voucher)])
            ->values()->all();
    }

    /**
     * The Tenant's Vouchers a banner or a pop-up can open now (Content): those that can be issued, and the Direct to
     * Wallet ones Members have now or from their first day, as v1.1's banner editor offers them.
     *
     * @return list<array{id: int, name: string}>
     */
    public function onOffer(): array
    {
        return Voucher::query()->live()->where('status', VoucherStatus::Active)->orderByRaw('lower(name)')->get()
            ->filter(fn (Voucher $voucher): bool => $voucher->isOnOffer())
            ->map(fn (Voucher $voucher): array => ['id' => $voucher->id, 'name' => $voucher->name])
            ->values()->all();
    }

    /**
     * How many days a copy given today can be used, its first and last days counted; null with no last day (Until
     * Paused, a direct Voucher's, which nothing gives).
     */
    private static function validDays(Voucher $voucher): ?int
    {
        [$from, $until] = $voucher->copyDays();

        return $until === null ? null : (int) $from->diffInDays($until) + 1;
    }

    /**
     * @param  list<string>  $memberIds  the Members it was for
     * @return array{issue_id: int, members: int, issued: int, already_held: int, capped: int, at_limit: int, not_eligible: int, skipped: list<string>}
     */
    private static function result(OfferIssue $issue, array $memberIds): array
    {
        $given = MemberVoucher::query()->where('offer_issue_id', $issue->id)->pluck('member_id')->flip();

        return [
            'issue_id' => $issue->id,
            'members' => $issue->members,
            'issued' => $issue->issued,
            'already_held' => $issue->already_held,
            'capped' => $issue->capped,
            'at_limit' => $issue->at_limit,
            'not_eligible' => $issue->not_eligible,
            'skipped' => array_values(array_filter($memberIds, fn (string $id): bool => ! isset($given[$id]))),
        ];
    }
}
