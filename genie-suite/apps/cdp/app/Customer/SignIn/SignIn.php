<?php

namespace App\Customer\SignIn;

use App\Customer\Consumer\AppDays;
use App\Customer\Consumer\ConsumerClient;
use App\Customer\CustomerDatabase;
use App\Customer\Members\Channel;
use App\Customer\Members\Member;
use App\Customer\Members\SignUp;
use App\Customer\Members\SignUpMember;
use App\Customer\Otp\OtpChallenge;
use App\Customer\Otp\OtpChallenges;
use App\Customer\Otp\OtpPurpose;
use App\Customer\Referrals\CannotRefer;
use App\Customer\Referrals\Referral;
use App\Customer\Referrals\Referrals;
use App\Http\Api\ApiProblem;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Throwable;

/**
 * Sign-in (ADR-030): a customer proves their phone with a code, and gets a Member Token. A phone that is no Member's
 * yet is signed up by it, with the outlet and the consent ticked under the privacy notice (ADR-023), as joining in the
 * channel of the backend that asked (slice 13c, R2); an existing
 * Member's profile and consent stay as they are, so default ticks never undo an Opt-out. The CDP keeps no session:
 * the app's backend keeps the token. Each sign-in counts the Member's day in that app (HITL 14).
 * A new Member who signs up in the app with a friend's referral code joins as their referral (D5).
 */
final readonly class SignIn
{
    public function __construct(private OtpChallenges $otps, private SignUpMember $signUp, private MemberTokens $tokens, private AppDays $days, private Referrals $referrals) {}

    /**
     * Sends a code to the phone, whether or not it is a Member's.
     *
     * @param  string  $phone  normalised (MalaysianPhone::mobile)
     *
     * @throws ApiProblem when a limit is reached
     */
    public function requestCode(string $phone, string $deviceId): OtpChallenge
    {
        return $this->otps->issue($phone, Member::query()->where('phone', $phone)->first(), OtpPurpose::SignIn, $deviceId);
    }

    /**
     * Checks the code, and signs the phone up if it is no Member's yet.
     *
     * @param  array{first_name: string|null, email: string|null}  $profile  for a new Member only
     * @param  list<Channel>  $granted  the channels left ticked, for a new Member only
     * @param  ConsumerClient  $client  the backend that asked: the token is for it, and a sign-up is in its channel
     * @param  string|null  $referralCode  the app's only: a friend's code, for a new Member; an existing one's is ignored
     * @return array{SignUp, string, CarbonImmutable, Referral|null} the Member (and whether they were signed up), the
     *                                                               token, when it expires, and the referral they
     *                                                               joined as
     *
     * @throws ApiProblem when the code is wrong or cannot be used
     */
    public function verify(string $challengeId, string $code, string $deviceId, array $profile, array $granted, string $outletId, ConsumerClient $client, ?string $referralCode = null): array
    {
        $challenge = $this->otps->verify($challengeId, $code, OtpPurpose::SignIn, $deviceId);

        $signUp = $this->signUp->handle($challenge->phone, $profile, $granted, $client->signUpOrigin($outletId));

        // Also when the Member signed up between the code and now, so the challenge did not name them.
        Member::withoutTimestamps(fn () => $signUp->member->forceFill(['phone_verified_at' => now()])->save());

        [$token, $expires] = $this->tokens->issue($signUp->member, $client->value);
        // A sign-in is a day the Member used the backend's app (HITL 14).
        $this->days->record($signUp->member->id, $client);

        $referral = null;

        // The Member is signed up and their code spent by now: a referral that can't be recorded never fails the
        // sign-in. It is recorded in a transaction of its own, so a failed one leaves the connection usable.
        if ($signUp->created && $referralCode !== null && $client === ConsumerClient::MobileApp) {
            try {
                $referral = CustomerDatabase::transaction(fn (): Referral => $this->referrals->accept($signUp->member, $referralCode, $deviceId));
            } catch (CannotRefer) {
                // Checked with the request; turned off or its Member moved down since: they join all the same.
            } catch (UniqueConstraintViolationException) {
                // A phone brings in one referral, and this one has (with the device check off, or two at once).
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        return [$signUp, $token, $expires, $referral];
    }
}
