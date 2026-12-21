<?php

namespace App\Customer\Members;

use App\Customer\CustomerDatabase;
use App\Customer\Otp\OtpChallenge;
use App\Customer\Otp\OtpChallenges;
use App\Customer\Otp\OtpPurpose;
use App\Http\Api\ApiProblem;
use App\Models\User;
use InvalidArgumentException;

/**
 * Add Member (HITL 61): staff add a customer who wants to join, a walk-in at HQ or one on the phone, in two steps as
 * the prototype's `members.html` does. First an SMS code goes to the mobile; then the customer reads it out and staff
 * type it, which proves the number is theirs before a Member is made. The Member joins at no outlet, with join source
 * and consent source Staff and the staff user; each channel's consent is recorded, granted only when staff ticked it
 * (none is ticked by default: staff speak for the customer). A number already on file is never added twice.
 */
final class AddMember
{
    public function __construct(private readonly OtpChallenges $challenges, private readonly SignUpMember $signUp) {}

    /**
     * Sends the code, or finds the Member who has the number already.
     *
     * @param  string  $phone  normalised (MalaysianPhone::mobile)
     *
     * @throws ApiProblem when the phone or the staff user has had too many codes
     */
    public function start(string $phone, User $by): OtpChallenge|Member
    {
        self::mustBeNormalised($phone);

        return Member::query()->where('phone', $phone)->first()
            ?? $this->challenges->issue($phone, null, OtpPurpose::AddMember, self::device($by));
    }

    /**
     * Checks the code and adds the Member. A code takes a try when wrong, so this runs outside any transaction.
     *
     * @param  string  $phone  normalised, the number the code was sent to
     * @param  array{first_name?: string|null, email?: string|null, birthday?: string|null}  $profile
     * @param  list<Channel>  $granted  the channels staff ticked
     *
     * @throws ApiProblem for a wrong, used or expired code
     */
    public function confirm(string $challengeId, string $code, string $phone, array $profile, array $granted, User $by): SignUp
    {
        self::mustBeNormalised($phone);

        $challenge = $this->challenges->verify($challengeId, $code, OtpPurpose::AddMember, self::device($by));

        // The code proves the number it was sent to, and only that one: the mobile was changed after it was sent.
        if ($challenge->phone !== $phone) {
            throw new ApiProblem(409, 'otp_expired', 'The code was sent to another number. Ask for a new one.');
        }

        $profile = array_filter($profile, fn (?string $value): bool => $value !== null && $value !== '');

        return CustomerDatabase::transaction(function () use ($phone, $profile, $granted, $by): SignUp {
            $signUp = $this->signUp->handle($phone, $profile, $granted, SignUpOrigin::staff($by->id));

            // Joined between the code and now (at a till, say): theirs stays as it is.
            if (! $signUp->created) {
                return $signUp;
            }

            // The code proved the phone. Not a profile edit, so `updated_at` stays.
            Member::withoutTimestamps(fn () => $signUp->member->forceFill(['phone_verified_at' => now()])->save());

            MemberAudit::query()->create([
                'member_id' => $signUp->member->id,
                'user_id' => $by->id,
                'action' => AuditAction::Added,
                'changes' => ['fields' => ['phone', ...array_keys($profile)]],
                'recorded_at' => now(),
            ]);

            return $signUp;
        });
    }

    /**
     * Codes are limited per device (OtpChallenges); a staff user is theirs, so one user cannot send codes without end,
     * while a colleague is not held up by them.
     */
    private static function device(User $by): string
    {
        return "staff:{$by->id}";
    }

    private static function mustBeNormalised(string $phone): void
    {
        if (MalaysianPhone::mobile($phone) !== $phone) {
            throw new InvalidArgumentException('A Member\'s phone must be a normalised Malaysian mobile.');
        }
    }
}
