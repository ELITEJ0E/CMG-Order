<?php

namespace App\Customer\Loyalty;

use App\Customer\CustomerDatabase;
use App\Customer\Members\Member;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Change Tier (CDP hi-fi v1.0 `member.html` More ▸ Change Tier, HITL 62): staff move a Member to another of the
 * programme's tiers, with a reason. The tier counts as reached today, for 12 months, as any tier does, so it adds no
 * rule: an order whose 12-month amount reaches a higher tier still moves them up, and the review 12 months on decides
 * after that. Recorded on the Member's tier history (reason Staff, who and why) only: the Change Log keeps the CDP's
 * settings and offers, not one Member's record, as the prototype's has no tier changes (the user, HITL 64).
 */
final class ChangeTier
{
    public function __construct(private readonly MemberTiers $tiers) {}

    public function handle(Member $member, string $tierCode, User $by, string $note): TierChange
    {
        return CustomerDatabase::transaction(function () use ($member, $tierCode, $by, $note): TierChange {
            // The lock every change to the Member's points and tier takes (MemberTiers' callers).
            $account = MemberPoints::lockFor($member->id);
            $programme = ProgrammeVersion::current();
            $to = $programme->tier($tierCode);
            // The tier the profile shows: theirs, or the one their amount gives while they have none yet.
            $from = $this->tiers->tierOf($account, $programme);

            if (! $programme->enabled) {
                throw ValidationException::withMessages(['tier' => __('Tiers are off while the loyalty programme is off.')]);
            }

            if ($to === null) {
                throw ValidationException::withMessages(['tier' => __('Choose a tier from the list.')]);
            }

            if ($from->code === $to->code) {
                throw ValidationException::withMessages(['tier' => __('They are :tier already.', ['tier' => $to->name])]);
            }

            return $this->tiers->set($account, $to, $by, $note);
        });
    }
}
