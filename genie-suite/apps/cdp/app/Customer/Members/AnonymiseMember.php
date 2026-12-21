<?php

namespace App\Customer\Members;

use App\Customer\CustomerDatabase;
use App\Customer\Loyalty\MemberPoints;
use App\Customer\Reservations\Reservation;
use App\Customer\Reservations\ReservationStatus;
use App\Models\User;

/**
 * Anonymise (HITL 10b, ADR-043), the Member's way out at their request under the PDPA, in place of Delete Member. The
 * Member stays as an unnamed Member ID with their orders and points, so no figure changes; their personal data moves
 * to `anonymised_members`, kept but shown nowhere, and their row no longer holds it. They leave every screen but All
 * Members' Closed tab and their orders-only profile, every Segment, Campaign and lookup, and their phone is free to
 * sign up again as a new Member.
 *
 * In one transaction, it also withdraws every consent the Member gave, so nothing is sent to them (D3), forgets the
 * phones the app registered for them, with their push tokens (slice 9c), moves their delivery addresses with the rest
 * of their personal data (HITL 11), lets go of the points held for their orders
 * (D7), and audits it with staff's reason (D10). It cannot be undone in the CDP.
 */
final class AnonymiseMember
{
    public const int REASON_MAX = 200;

    /** The personal data that moves to `anonymised_members`. */
    public const array PERSONAL = ['phone', 'first_name', 'last_name', 'email', 'birthday', 'gender'];

    public function handle(Member $member, ?string $reason, User $by): void
    {
        CustomerDatabase::transaction(function () use ($member, $reason, $by): void {
            // Points-to-cash takes the same lock before it holds points, so nothing is held after the release.
            MemberPoints::lockFor($member->id);
            // Their addresses change under this lock (HITL 11), so none is added after they are moved.
            Member::query()->whereKey($member->id)->lockForUpdate()->sole();
            $addresses = $member->addresses()->get();

            foreach (Member::grantedChannels([$member->id])->get($member->id, []) as $channel) {
                MemberConsent::query()->create([
                    'member_id' => $member->id,
                    'channel' => $channel,
                    'granted' => false,
                    'source' => ConsentSource::Deletion,
                    'recorded_at' => now(),
                ]);
            }

            $member->pushDevices()->delete();

            Reservation::query()->where('member_id', $member->id)->where('status', ReservationStatus::Held)
                ->update(['status' => ReservationStatus::Released, 'released_at' => now()]);

            $now = now();
            CustomerDatabase::connection()->table('anonymised_members')->insert([
                'member_id' => $member->id,
                'tenant_id' => $member->tenant_id,
                ...array_map(fn (string $column): mixed => $member->getRawOriginal($column), array_combine(self::PERSONAL, self::PERSONAL)),
                'addresses' => $addresses->isEmpty() ? null : json_encode($addresses->map(fn (MemberAddress $address): array => $address->toRecord())->all()),
                'anonymised_at' => $now,
            ]);
            MemberAddress::query()->where('member_id', $member->id)->delete();

            // One save: the row loses its personal data as it leaves, so it is never live without a phone.
            $member->forceFill([...array_fill_keys(self::PERSONAL, null), 'deleted_at' => $now])->save();

            MemberAudit::query()->create([
                'member_id' => $member->id,
                'user_id' => $by->id,
                'action' => AuditAction::Deleted,
                'changes' => $reason === null ? null : ['reason' => $reason],
                'recorded_at' => $now,
            ]);
        });
    }
}
