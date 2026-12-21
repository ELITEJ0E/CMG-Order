<?php

namespace App\Customer\Members\Http;

use App\Customer\Members\Member;
use App\Customer\Members\ReplacePhone;
use App\Customer\Otp\OtpChallenges;
use App\Http\Api\ApiProblem;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;

/**
 * Replace Mobile Number on the Member's page (CDP v1.1 `member.html`, gaps W6 MB-20), with the permission Do Not
 * Direct Market and Add Member need: Send OTP, then Confirm with the code the Member read out. The first step answers the dialog in JSON, as Add
 * Member's does; the number changes only on the second.
 */
final class ReplacePhoneController
{
    public function start(ReplacePhoneRequest $request, Member $member, ReplacePhone $replace): JsonResponse
    {
        try {
            $outcome = $replace->start($member, $request->phone(), self::user($request));
        } catch (ApiProblem $problem) {
            throw ValidationException::withMessages(['phone' => AddMemberController::sendFailure($problem)]);
        }

        if ($outcome instanceof Member) {
            throw ValidationException::withMessages(['phone' => self::taken()]);
        }

        return response()->json(['challenge' => $outcome->id, 'phone' => $outcome->phone, 'minutes' => OtpChallenges::TTL_MINUTES]);
    }

    public function confirm(ReplacePhoneRequest $request, Member $member, ReplacePhone $replace): RedirectResponse
    {
        try {
            $taken = $replace->confirm($member, $request->string('challenge')->toString(), $request->string('code')->toString(), $request->phone(), self::user($request));
        } catch (ApiProblem $problem) {
            throw ValidationException::withMessages(['code' => AddMemberController::codeFailure($problem)]);
        }

        if ($taken !== null) {
            throw ValidationException::withMessages(['code' => self::taken()]);
        }

        return to_route('members.show', $member)->with('status', __('Mobile number replaced. The old number is released.'));
    }

    private static function taken(): string
    {
        return __('This number belongs to another member, so it cannot be used. Replace Mobile Number does not combine two accounts.');
    }

    private static function user(ReplacePhoneRequest $request): User
    {
        /** @var User */
        return $request->user();
    }
}
