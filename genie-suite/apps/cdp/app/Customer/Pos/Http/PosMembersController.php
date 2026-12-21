<?php

namespace App\Customer\Pos\Http;

use App\Customer\Api\MemberResource;
use App\Customer\Members\Member;
use App\Customer\Members\SignUpMember;
use App\Http\Api\ApiProblem;
use App\Http\Api\RespondsWithProblem;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;

/**
 * Members at the Genie POS till: look a customer up by phone, or sign them up (contract §3.1 and §3.2).
 */
#[Group('Members')]
final class PosMembersController
{
    /**
     * Look a Member up
     *
     * By the phone the customer gives at the till.
     */
    #[RespondsWithProblem(404, 'member_not_found', 'No Member has this phone. POS may offer sign-up.')]
    #[RespondsWithProblem(422, 'invalid_phone', 'The phone is not a Malaysian mobile number: the cashier mistyped it.')]
    public function lookup(LookupMemberRequest $request): MemberResource
    {
        $member = Member::query()->where('phone', $request->mobile())->first()
            ?? throw new ApiProblem(404, 'member_not_found', 'No Member has this phone.');

        return new MemberResource($member);
    }

    /**
     * Sign a Member up
     *
     * With the consent recorded at the till on every channel, ticked by default under the terminal's privacy notice
     * (ADR-023). `201` with the new Member, or `200` with the Member who already has this phone, unchanged: their
     * profile and consent stay as they were.
     */
    #[Response(201, 'The new Member.', type: MemberResource::class)]
    #[Response(200, 'The Member who already has this phone, unchanged.', type: MemberResource::class)]
    #[RespondsWithProblem(422, 'invalid_phone', 'The phone is not a Malaysian mobile number: the cashier mistyped it.')]
    public function store(SignUpMemberRequest $request, SignUpMember $signUp): JsonResponse
    {
        $result = $signUp->handle($request->mobile(), $request->profile(), $request->granted(), $request->askedBy());

        return (new MemberResource($result->member))->response()->setStatusCode($result->created ? 201 : 200);
    }
}
