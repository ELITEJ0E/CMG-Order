<?php

namespace App\Customer\Members;

use App\Customer\CustomerDatabase;
use App\Customer\Moments\MomentKind;
use App\Customer\Moments\Moments;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use InvalidArgumentException;

/**
 * Signs a customer up as a Member of the current Tenant, at a Genie POS outlet (slice 5, D6), in the mini program
 * (slice 13a, P5) or by staff in the CDP (HITL 61, AddMember), with the consent recorded there: every channel defaults to yes under a privacy notice, and the
 * customer may untick any (ADR-023). When consent was sent, every channel gets a row: granted for the ticked ones,
 * refused for the rest. A phone that is already a Member returns that Member unchanged, so a retry is safe. A new
 * Member's `joined` Moment is written with them (slice 10, D12).
 */
final class SignUpMember
{
    public function __construct(private readonly Moments $moments) {}

    /**
     * @param  string  $phone  A Malaysian mobile, normalised (MalaysianPhone::mobile).
     * @param  array{first_name?: string|null, last_name?: string|null, email?: string|null}  $profile
     * @param  list<Channel>|null  $granted  The channels left ticked, or null when no consent was sent (an offline
     *                                       capture without it): then nothing is recorded, never a default.
     * @param  CarbonInterface|null  $at  When the customer signed up, if not now (an order captured offline).
     */
    public function handle(string $phone, array $profile, ?array $granted, SignUpOrigin $origin, ?CarbonInterface $at = null): SignUp
    {
        if (MalaysianPhone::mobile($phone) !== $phone) {
            throw new InvalidArgumentException('A Member\'s phone must be a normalised Malaysian mobile.');
        }

        $existing = Member::query()->where('phone', $phone)->first();

        if ($existing !== null) {
            return new SignUp($existing, created: false);
        }

        $at ??= now();

        try {
            return CustomerDatabase::transaction(function () use ($phone, $profile, $granted, $origin, $at): SignUp {
                $member = new Member(['phone' => $phone, ...$profile]);
                $member->forceFill([
                    'join_source' => $origin->source,
                    'joined_outlet_id' => $origin->outletId,
                    'created_at' => $at,
                    // When the row was written, not when the customer signed up: the warehouse loads Members changed
                    // since its last run, and an offline capture's sign-up time can be days before it arrives.
                    'updated_at' => now(),
                ])->save();

                foreach ($granted === null ? [] : Channel::askedAt($origin->source) as $channel) {
                    MemberConsent::query()->create([
                        'member_id' => $member->id,
                        'channel' => $channel,
                        'granted' => in_array($channel, $granted, true),
                        'source' => $origin->consentSource(),
                        'outlet_id' => $origin->outletId,
                        'pos_staff_id' => $origin->staffId,
                        'user_id' => $origin->userId,
                        'recorded_at' => $at,
                    ]);
                }

                $this->moments->record($member->tenant_id, $member->id, MomentKind::Joined, $at);

                return new SignUp($member, created: true);
            });
        } catch (UniqueConstraintViolationException) {
            // Signed up by another request between the lookup and the insert.
            return new SignUp(Member::query()->where('phone', $phone)->firstOrFail(), created: false);
        }
    }
}
