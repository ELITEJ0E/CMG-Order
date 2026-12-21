<?php

namespace App\Customer\Offers;

use App\Customer\BusinessDay;
use App\Customer\CustomerDatabase;
use App\Customer\Loyalty\ProgrammeVersion;
use App\Customer\Members\Member;
use App\Customer\Vouchers\CannotIssueVoucher;
use App\Customer\Vouchers\Voucher;
use App\Customer\Vouchers\VoucherWallets;
use App\Tenancy\CurrentTenant;

/**
 * The Customer API's offers for the rest of the CDP (slice 13g): a Campaign's Broadcast or an Automation run hands it
 * its offer and its Members' IDs, and it puts a Voucher in their Wallets (VoucherWallets), or records whom a points
 * offer reached (D11), who can then earn it. Giving again for the same source returns the first issue, and does
 * nothing.
 */
final readonly class Offers
{
    public function __construct(private VoucherWallets $wallets, private CurrentTenant $tenant) {}

    /**
     * Refuses an offer that cannot go out now, before anything is sent, saying why: a Voucher that is a draft, paused,
     * ended, expired or out of copies, or points while loyalty is off (D17).
     *
     * @throws CannotGiveOffer
     */
    public function check(Offer $offer): void
    {
        if ($offer->kind === OfferKind::Voucher) {
            $problem = $this->wallets->problem((int) $offer->voucherId);

            if ($problem !== null) {
                throw new CannotGiveOffer($problem);
            }

            return;
        }

        if (! $this->canOfferPoints()) {
            throw new CannotGiveOffer(__('Loyalty is off, so points cannot be offered.'));
        }
    }

    /**
     * Whether a points offer can go out now: only while loyalty is on (D17).
     */
    public function canOfferPoints(): bool
    {
        return ProgrammeVersion::current()->enabled;
    }

    /**
     * Gives the offer to the Members, and returns its Offer Issue's ID. Members who were deleted are left out (slice
     * 14), and a profile offer leaves out the Members whose profile is complete already, and counts them (D11).
     *
     * @param  list<string>  $memberIds
     *
     * @throws CannotGiveOffer
     */
    public function give(Offer $offer, array $memberIds, IssueSource $source): int
    {
        return $this->giveUpToCap($offer, $memberIds, $source, false)['issue_id'];
    }

    /**
     * Gives the offer as `give` does, and says whom it left out. A Voucher's total cap (ADR-041): with `$upToCap`, as
     * for an Automation run, it is given while copies are left and the rest are left out, counted as `capped`;
     * without, as for a Campaign's Broadcast, it is refused when too few copies are left. Members at their
     * per-Member limit of the Voucher, or not among those it is for (its tiers or Segments), are left out either way. A points offer leaves out no one but the deleted and
     * the complete.
     *
     * @param  list<string>  $memberIds
     * @param  array<string, string>  $occasions  Member ID => the day the Member's copy is for, `Y-m-d` (VoucherWallets::issue)
     * @return array{issue_id: int, skipped: list<string>, capped: int, at_limit: int, not_eligible: int}
     *
     * @throws CannotGiveOffer
     */
    public function giveUpToCap(Offer $offer, array $memberIds, IssueSource $source, bool $upToCap = true, array $occasions = []): array
    {
        if ($offer->kind === OfferKind::Voucher) {
            try {
                $issue = $this->wallets->issue((int) $offer->voucherId, $memberIds, $source, $upToCap, $occasions);
            } catch (CannotIssueVoucher $exception) {
                throw new CannotGiveOffer($exception->getMessage());
            }

            return ['issue_id' => $issue['issue_id'], 'skipped' => $issue['skipped'], 'capped' => $issue['capped'], 'at_limit' => $issue['at_limit'], 'not_eligible' => $issue['not_eligible']];
        }

        return ['issue_id' => $this->givePoints($offer, $memberIds, $source), 'skipped' => [], 'capped' => 0, 'at_limit' => 0, 'not_eligible' => 0];
    }

    /**
     * @param  list<string>  $memberIds
     *
     * @throws CannotGiveOffer
     */
    private function givePoints(Offer $offer, array $memberIds, IssueSource $source): int
    {
        return CustomerDatabase::transaction(function () use ($offer, $memberIds, $source): int {
            // Its key is unique, so a second try at the same time fails and is tried again.
            $earlier = OfferIssue::query()->where('issue_key', $source->key)->first();

            if ($earlier !== null) {
                return $earlier->id;
            }

            $this->check($offer);
            $memberIds = array_values(array_unique($memberIds));
            $today = BusinessDay::today();
            $issue = OfferIssue::query()->create([
                'offer' => $offer->kind,
                'points' => $offer->points,
                'starts_on' => $today->toDateString(),
                'ends_on' => $today->addDays((int) $offer->days - 1)->toDateString(),
                'source' => $source->kind,
                'source_name' => $source->name,
                'issue_key' => $source->key,
                'segment_id' => $source->segmentId,
                'segment_version_id' => $source->segmentVersionId,
                'segment_name' => $source->segmentName,
                'facts_as_of' => $source->factsAsOf?->toDateString(),
                'issued_by' => $source->userId,
                'members' => count($memberIds),
                'issued' => 0,
                'already_held' => 0,
                'already_complete' => 0,
                'issued_at' => now(),
            ]);
            $reached = 0;
            $complete = 0;

            foreach (array_chunk($memberIds, 1000) as $chunk) {
                // Live Members only: a deleted Member may still be in the Segment until the warehouse's next build.
                $live = Member::query()->whereIn('id', $chunk)->pluck('id');

                if ($offer->kind === OfferKind::Profile) {
                    $done = Member::query()->whereIn('id', $chunk)->profileComplete()->pluck('id');
                    $live = $live->diff($done);
                    $complete += $done->count();
                }

                OfferMember::query()->insert($live->map(fn (string $memberId): array => [
                    'tenant_id' => $this->tenant->id(),
                    'offer_issue_id' => $issue->id,
                    'member_id' => $memberId,
                ])->values()->all());
                $reached += $live->count();
            }

            $issue->forceFill(['issued' => $reached, 'already_complete' => $complete])->save();

            return $issue->id;
        });
    }

    /**
     * Each issue's counts, for the Broadcasts and Automation runs that made them.
     *
     * @param  list<int>  $issueIds
     * @return array<int, array{issue_id: int, capped: int, at_limit: int, not_eligible: int, offer: string, members: int, issued: int, already_held: int, already_complete: int}>
     */
    public function issues(array $issueIds): array
    {
        return OfferIssue::query()->whereKey($issueIds)->get()
            ->mapWithKeys(fn (OfferIssue $issue): array => [$issue->id => [
                'issue_id' => $issue->id,
                'capped' => $issue->capped,
                'at_limit' => $issue->at_limit,
                'not_eligible' => $issue->not_eligible,
                'offer' => $issue->offer->value,
                'members' => $issue->members,
                'issued' => $issue->issued,
                'already_held' => $issue->already_held,
                'already_complete' => $issue->already_complete,
            ]])
            ->all();
    }
}
