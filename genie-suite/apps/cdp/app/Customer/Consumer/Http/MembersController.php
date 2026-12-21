<?php

namespace App\Customer\Consumer\Http;

use App\Customer\Api\MemberResource;
use App\Customer\Consumer\ConsumerClient;
use App\Customer\Referrals\CannotRefer;
use App\Customer\Referrals\Referrals;
use App\Customer\SignIn\SignIn;
use App\Http\Api\ApiProblem;
use App\Http\Api\RespondsWithProblem;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\HeaderParameter;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;

/**
 * Sign-in (consumer contract §3.1, ADR-030): the customer proves their phone with a code, which signs a new phone up,
 * and the Mini Program Backend gets a Member Token to keep as the customer's session. Its `sub` is the `member_id`
 * that goes on the order they earn on, and that points are spent for.
 */
#[Group('Members', 'Sign the customer in with a code sent to their phone, which signs a new phone up. Keep the Member Token as their session; its `sub` is the `member_id` that goes on the order they earn on.', weight: 1)]
final class MembersController
{
    /**
     * Send a code to sign in
     *
     * Sends a 6-digit code to the phone, whether or not it is a Member's. It works once, for 5 minutes, with 5 tries,
     * and a new code ends the one before. Codes are limited per phone (3 in 10 minutes, 10 a day) and per device (10
     * an hour).
     */
    #[HeaderParameter('Genie-Device-Id', 'The mini program\'s ID for the customer\'s phone, the same on every request from it: 1 to 100 visible ASCII characters.', required: true, type: 'string', example: 'device-8f14e45f')]
    #[Response(201, 'The code was sent.', type: SignInCodeResource::class)]
    #[RespondsWithProblem(422, 'invalid_phone', 'The phone is not a Malaysian mobile number.')]
    public function requestCode(RequestSignInCodeRequest $request, SignIn $signIn): JsonResponse
    {
        return (new SignInCodeResource($signIn->requestCode($request->mobile(), $request->deviceId())))->response()->setStatusCode(201);
    }

    /**
     * Sign in with the code
     *
     * `200` with the Member who has the phone, unchanged: the profile and consent sent are ignored. `201` with a new
     * Member, signed up with them: joined at the outlet in the caller's channel (the mini program or the app), with the consent left ticked under the
     * privacy notice. In the app, a new Member who brings a friend's `referral_code` joins as their referral (`referral`).
     * Either way, with a Member Token: for 12 hours to the mini program, 30 days to the app. A wrong code takes a try: send each try with a new
     * `Idempotency-Key`. Checks are limited per device (20 an hour).
     */
    #[HeaderParameter('Genie-Device-Id', 'The mini program\'s ID for the customer\'s phone, the same on every request from it: 1 to 100 visible ASCII characters.', required: true, type: 'string', example: 'device-8f14e45f')]
    #[Response(200, 'The Member who has the phone, signed in.', type: SignInResource::class)]
    #[Response(201, 'A new Member, signed up and in.', type: SignInResource::class)]
    #[RespondsWithProblem(422, 'otp_invalid', 'The code is wrong. `attempts_left` says how many tries are left.')]
    #[RespondsWithProblem(422, 'referral_code_unknown', 'In the app: no Member has `referral_code`. The code sent is not checked, so it can be tried again without the referral code.')]
    #[RespondsWithProblem(422, 'referral_code_closed', 'In the app: `referral_code` can\'t be used now (referrals are off, or its Member may not refer). The code sent is not checked.')]
    #[RespondsWithProblem(409, 'otp_expired', 'The code expired, was used, ran out of tries or was replaced: ask for a new one.')]
    public function verify(SignInRequest $request, SignIn $signIn, Referrals $referrals): JsonResponse
    {
        // A code that can't be used is refused before the sign-in code is checked, so the customer can try again without it.
        if ($request->referralCode() !== null) {
            try {
                $referrals->referrerFor($request->referralCode());
            } catch (CannotRefer $refused) {
                throw new ApiProblem(422, $refused->reason, $refused->getMessage());
            }
        }

        [$signUp, $token, $expires, $referral] = $signIn->verify(
            $request->string('challenge_id')->toString(),
            $request->string('code')->toString(),
            $request->deviceId(),
            $request->profile(),
            $request->granted(),
            $request->string('outlet_id')->toString(),
            ConsumerClient::of($request),
            $request->referralCode(),
        );

        return (new SignInResource($signUp->member, $token, $expires, $referral))->response()->setStatusCode($signUp->created ? 201 : 200);
    }

    /**
     * Show the Member's standing
     *
     * The signed-in Member's tier and points now, the same Member object Sign-in answers: read it again to show the
     * points an order earned, once the CDP has processed its `OrderCompleted`. For either backend. It is not the
     * account, which stays the mobile app's: no phone, profile or consent.
     *
     * @param  string  $member  The `sub` of the customer's Member Token.
     */
    #[RespondsWithProblem(404, 'member_not_found', 'The Tenant has no Member with this `member_id`.')]
    public function standing(string $member): MemberResource
    {
        return new MemberResource(SignedInMember::find($member));
    }
}
