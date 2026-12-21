<?php

namespace App\Customer\Members;

use App\Customer\CustomerDatabase;
use App\Customer\Otp\OtpChallenge;
use App\Customer\Otp\OtpChallenges;
use App\Customer\Otp\OtpPurpose;
use App\Http\Api\ApiProblem;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use InvalidArgumentException;

/**
 * Replace Mobile Number (CDP v1.1 `member.html`, gaps W6 MB-20): staff put a Member's new number on their account, in
 * two steps as Add Member does. First an SMS code goes to the new number; then the Member reads it out and staff type
 * it, which proves the number is theirs. Only then does the number change, verified, and the change is audited with the
 * old and the new number. Points, orders, Vouchers, tier and consent stay with the account, and the old number is
 * free for anyone to join with. A number that is another Member's is never used: this does not combine two accounts.
 */
final class ReplacePhone
{
    public function __construct(private readonly OtpChallenges $challenges) {}

    /**
     * Sends the code to the new number, or finds the Member who has it already.
     *
     * @param  string  $phone  normalised (MalaysianPhone::mobile), not the Member's own
     *
     * @throws ApiProblem when the phone or the staff user has had too many codes
     */
    public function start(Member $member, string $phone, User $by): OtpChallenge|Member
    {
        self::mustBeNew($member, $phone);

        return Member::query()->where('phone', $phone)->first()
            ?? $this->challenges->issue($phone, $member, OtpPurpose::ReplacePhone, self::device($by));
    }

    /**
     * Checks the code and replaces the number. A code takes a try when wrong, so this runs outside any transaction.
     *
     * @param  string  $phone  normalised, the number the code was sent to
     * @return Member|null the Member who took the number between the code and now, in which case nothing changed
     *
     * @throws ApiProblem for a wrong, used or expired code, or one sent for another number or Member
     */
    public function confirm(Member $member, string $challengeId, string $code, string $phone, User $by): ?Member
    {
        self::mustBeNew($member, $phone);

        $challenge = $this->challenges->verify($challengeId, $code, OtpPurpose::ReplacePhone, self::device($by));

        // The code proves the number it was sent to, for the Member it was sent for, and only that.
        if ($challenge->phone !== $phone || $challenge->member_id !== $member->id) {
            throw new ApiProblem(409, 'otp_expired', 'The code was sent for another number. Ask for a new one.');
        }

        try {
            CustomerDatabase::transaction(function () use ($member, $phone, $by): void {
                $locked = Member::query()->whereKey($member->id)->lockForUpdate()->sole();
                $from = $locked->phone;

                $locked->forceFill(['phone' => $phone, 'phone_verified_at' => now()])->save();

                MemberAudit::query()->create([
                    'member_id' => $locked->id,
                    'user_id' => $by->id,
                    'action' => AuditAction::Edited,
                    'changes' => ['fields' => ['phone'], 'phone' => ['from' => $from, 'to' => $phone]],
                    'recorded_at' => $locked->updated_at,
                ]);
            });
        } catch (UniqueConstraintViolationException $taken) {
            // Another Member took the number between the code and now (joined at a till, say).
            return Member::query()->where('phone', $phone)->first() ?? throw $taken;
        }

        return null;
    }

    /**
     * Codes are limited per device (OtpChallenges); a staff user is theirs, as for Add Member.
     */
    private static function device(User $by): string
    {
        return "staff:{$by->id}";
    }

    private static function mustBeNew(Member $member, string $phone): void
    {
        if (MalaysianPhone::mobile($phone) !== $phone || $phone === $member->phone) {
            throw new InvalidArgumentException('A new phone must be a normalised Malaysian mobile, other than the Member\'s.');
        }
    }
}
