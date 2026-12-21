<?php

namespace App\Customer\Members\Http;

use App\Customer\Members\AddMember;
use App\Customer\Members\Member;
use App\Customer\Otp\OtpChallenges;
use App\Http\Api\ApiProblem;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Add Member on All Members (HITL 61), the prototype's two dialogs: Send OTP and Add, then Confirm and Add. The first
 * step answers the dialog in JSON, the code's challenge or the Member who has the number already: not as flash data,
 * which another request in the session (Import History's poll in another tab) could take first.
 */
final class AddMemberController
{
    public function start(AddMemberRequest $request, AddMember $add): JsonResponse
    {
        try {
            $outcome = $add->start($request->phone(), self::user($request));
        } catch (ApiProblem $problem) {
            throw ValidationException::withMessages(['phone' => self::sendFailure($problem)]);
        }

        return response()->json($outcome instanceof Member
            ? ['existing' => ['id' => $outcome->id, 'name' => $outcome->name ?? $outcome->code]]
            : ['challenge' => $outcome->id, 'phone' => $outcome->phone, 'minutes' => OtpChallenges::TTL_MINUTES]);
    }

    public function confirm(AddMemberRequest $request, AddMember $add): RedirectResponse
    {
        try {
            $signUp = $add->confirm(
                $request->string('challenge')->toString(),
                $request->string('code')->toString(),
                $request->phone(),
                $request->profile(),
                $request->granted(),
                self::user($request),
            );
        } catch (ApiProblem $problem) {
            throw ValidationException::withMessages(['code' => self::codeFailure($problem)]);
        }

        if (! $signUp->created) {
            return to_route('members.show', $signUp->member)->with('status', __('This number joined meanwhile, so nothing was added. Here is their record.'));
        }

        // Read back for the Member ID, which the database makes.
        $member = $signUp->member->fresh() ?? $signUp->member;

        return back()->with('status', __('Member added: :who. They start with no points.', ['who' => $member->name ?? $member->code]));
    }

    /** Why a code could not be sent, as staff read it: Replace Mobile Number's too. */
    public static function sendFailure(ApiProblem $problem): string
    {
        return $problem->errorCode === 'rate_limited'
            ? __('Too many codes were sent to this number or by you. Try again in :minutes minutes.', ['minutes' => (int) ceil(((int) ($problem->headers['Retry-After'] ?? 60)) / 60)])
            : __('The code could not be sent. Try again later.');
    }

    /** Why a code was refused, as staff read it: Replace Mobile Number's too. */
    public static function codeFailure(ApiProblem $problem): string
    {
        return match ($problem->errorCode) {
            'otp_invalid' => ($problem->extensions['attempts_left'] ?? 0) > 0
                ? __("That code doesn't match. Check the latest SMS.")
                : __("That code doesn't match, and it has no tries left. Send a new code."),
            'rate_limited' => __('Too many codes were checked. Try again later.'),
            default => __('This code expired or was replaced. Send a new code.'),
        };
    }

    private static function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
