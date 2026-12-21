<?php

namespace App\Customer\Members;

use App\Customer\CustomerDatabase;
use App\Customer\Moments\MomentKind;
use App\Customer\Moments\Moments;
use App\Customer\Offers\ProfileOffers;

/**
 * A signed-in Member's own changes, through the mini program or the app (K3, slice 13c): their profile, audited on
 * their trail with the channel and no staff user (R5), and their consent per channel, recorded with the channel as
 * its source (M5, R2). The phone is not theirs to change (K3).
 */
final readonly class SelfService
{
    /** The profile fields a Member edits themselves (R3). */
    public const array FIELDS = ['first_name', 'last_name', 'email', 'birthday', 'gender'];

    public function __construct(private ProfileOffers $profileOffers, private Moments $moments) {}

    /**
     * Saves the Member's edit. Fields left out stay as they are, and a null clears one. An edit that changes nothing
     * is not audited. An edit that completes the profile earns a profile offer's points (slice 13g, D12) and is a Moment
     * an Automation acts on (K8a).
     *
     * @param  array<string, mixed>  $profile  some of FIELDS, validated
     * @param  ConsentSource  $source  the channel: `mini_program` or `app`
     */
    public function updateProfile(Member $member, array $profile, ConsentSource $source): Member
    {
        $wasComplete = $member->isProfileComplete();
        $member->fill(array_intersect_key($profile, array_flip(self::FIELDS)));

        if (! $member->isDirty()) {
            return $member;
        }

        CustomerDatabase::transaction(function () use ($member, $source, $wasComplete): void {
            $fields = array_values(array_intersect(self::FIELDS, array_keys($member->getDirty())));
            $member->save();

            MemberAudit::query()->create([
                'member_id' => $member->id,
                'user_id' => null,
                'action' => AuditAction::SelfEdited,
                'changes' => ['fields' => $fields, 'source' => $source->value],
                'recorded_at' => $member->updated_at,
            ]);

            if (! $wasComplete && $member->isProfileComplete()) {
                $this->profileOffers->completed($member);
                $this->moments->record($member->tenant_id, $member->id, MomentKind::ProfileCompleted, $member->updated_at);
            }
        });

        return $member;
    }

    /**
     * Records the Member's consent on each channel given. A channel whose consent does not change adds no row, so
     * sending the same choice again changes nothing. Email can be granted with no email on the profile (R4): nothing is emailed until there is one.
     *
     * @param  array<string, bool>  $consent  by Channel value
     * @param  ConsentSource  $source  the channel, `mini_program` or `app`, or the opt-out page's (slices 9b, 9d)
     */
    public function setConsent(Member $member, array $consent, ConsentSource $source): void
    {
        CustomerDatabase::transaction(function () use ($member, $consent, $source): void {
            // Locked so that two changes at once cannot both add a row for the same choice.
            Member::query()->whereKey($member->id)->lockForUpdate()->sole();
            $current = MemberConsent::current()->where('member_id', $member->id)->get()->keyBy(fn (MemberConsent $row): string => $row->channel->value);
            $now = now();

            foreach (Channel::cases() as $channel) {
                if (! array_key_exists($channel->value, $consent)) {
                    continue;
                }

                $granted = $consent[$channel->value];

                // With no row there is no consent, so withdrawing it changes nothing either.
                if (($current->get($channel->value)?->granted ?? false) === $granted) {
                    continue;
                }

                MemberConsent::query()->create([
                    'member_id' => $member->id,
                    'channel' => $channel,
                    'granted' => $granted,
                    'source' => $source,
                    'recorded_at' => $now,
                ]);
            }
        });
    }
}
