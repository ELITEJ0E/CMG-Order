<?php

namespace App\Customer\Members;

use App\Customer\CustomerDatabase;
use App\Http\Api\ApiProblem;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;

/**
 * A signed-in Member's delivery addresses (HITL 11), which they keep in the app: up to MAX, one of them their primary.
 * Their first address is their primary, as is one they mark so; when the primary is removed, their newest other one
 * takes its place. Each change is on the Member's audit trail as their own edit, with the channel (slice 13c, R5).
 * The Member's row is locked for each change, so two at once cannot pass the cap or leave two primaries.
 */
final class MemberAddresses
{
    /** The most addresses a Member keeps. */
    public const int MAX = 10;

    /**
     * @return Collection<int, MemberAddress>
     */
    public function of(Member $member): Collection
    {
        return $member->addresses()->get();
    }

    /**
     * @param  array<string, mixed>  $address  MemberAddress::FIELDS, validated
     *
     * @throws ApiProblem when they keep MAX already
     */
    public function add(Member $member, array $address, bool $primary, ConsentSource $source): MemberAddress
    {
        return CustomerDatabase::transaction(function () use ($member, $address, $primary, $source): MemberAddress {
            self::lock($member);
            $count = MemberAddress::query()->where('member_id', $member->id)->count();

            if ($count >= self::MAX) {
                throw new ApiProblem(409, 'too_many_addresses', 'The Member keeps '.self::MAX.' addresses already: remove one first.');
            }

            $primary = $primary || $count === 0;

            if ($primary) {
                self::unsetPrimary($member);
            }

            $added = MemberAddress::query()->create([
                ...self::fields($address),
                'member_id' => $member->id,
                'is_primary' => $primary,
            ]);

            self::audit($member, 'added', $source);

            return $added;
        });
    }

    /**
     * Replaces the address's fields; `$primary` makes it their primary. A primary stays one until another is made so.
     *
     * @param  array<string, mixed>  $address  MemberAddress::FIELDS, validated
     *
     * @throws ApiProblem when it is not one of theirs
     */
    public function update(Member $member, string $addressId, array $address, bool $primary, ConsentSource $source): MemberAddress
    {
        return CustomerDatabase::transaction(function () use ($member, $addressId, $address, $primary, $source): MemberAddress {
            self::lock($member);
            $found = self::find($member, $addressId);
            $found->fill(self::fields($address));

            if ($primary && ! $found->is_primary) {
                self::unsetPrimary($member);
                $found->is_primary = true;
            }

            if ($found->isDirty()) {
                $found->save();
                self::audit($member, 'updated', $source);
            }

            return $found;
        });
    }

    /**
     * @throws ApiProblem when it is not one of theirs
     */
    public function remove(Member $member, string $addressId, ConsentSource $source): void
    {
        CustomerDatabase::transaction(function () use ($member, $addressId, $source): void {
            self::lock($member);
            $found = self::find($member, $addressId);
            $found->delete();

            if ($found->is_primary) {
                $member->addresses()->first()?->forceFill(['is_primary' => true])->save();
            }

            self::audit($member, 'removed', $source);
        });
    }

    /**
     * @throws ApiProblem when they were anonymised since they were found
     */
    private static function lock(Member $member): void
    {
        Member::query()->whereKey($member->id)->lockForUpdate()->first()
            ?? throw new ApiProblem(404, 'member_not_found', 'The Tenant has no Member with this `member_id`.');
    }

    /**
     * @throws ApiProblem
     */
    private static function find(Member $member, string $addressId): MemberAddress
    {
        $found = Str::isUuid($addressId) ? MemberAddress::query()->where('member_id', $member->id)->whereKey($addressId)->first() : null;

        return $found ?? throw new ApiProblem(404, 'address_not_found', 'The Member has no address with this `id`.');
    }

    private static function unsetPrimary(Member $member): void
    {
        MemberAddress::query()->where('member_id', $member->id)->where('is_primary', true)->update(['is_primary' => false, 'updated_at' => now()]);
    }

    /**
     * @param  array<string, mixed>  $address
     * @return array<string, mixed>
     */
    private static function fields(array $address): array
    {
        $fields = array_intersect_key($address, array_flip(MemberAddress::FIELDS));
        $fields['line2'] = ($fields['line2'] ?? null) === '' ? null : ($fields['line2'] ?? null);

        return $fields;
    }

    /**
     * On the Member's trail as their own edit of their addresses, as a profile edit is (R5): what they did, not the
     * address, which the trail does not copy.
     */
    private static function audit(Member $member, string $change, ConsentSource $source): void
    {
        MemberAudit::query()->create([
            'member_id' => $member->id,
            'user_id' => null,
            'action' => AuditAction::SelfEdited,
            'changes' => ['fields' => ['addresses'], 'address' => $change, 'source' => $source->value],
            'recorded_at' => now(),
        ]);
    }
}
