<?php

namespace App\Customer\Consumer\Http;

use App\Customer\Consumer\ConsumerClient;
use App\Customer\Members\MemberAddresses;
use App\Http\Api\RespondsWithProblem;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/**
 * A signed-in Member's delivery addresses (HITL 11), part of their account, so the mobile app's only (R1).
 */
#[Group('Addresses', 'A signed-in Member\'s delivery addresses, in Malaysia, part of their account: the mobile app\'s backend only (the mini program gets `403 account_app_only`; the mini program\'s orders keep their own addresses). Up to 10 a Member, one of them their primary, which gives the City and State staff see. Name the Member by the `sub` of their Member Token. Each change is recorded as done in the app.', weight: 2)]
final class AddressesController
{
    /**
     * List the Member's addresses
     *
     * Their primary address first, then the newest.
     *
     * @param  string  $member  The `sub` of the customer's Member Token.
     */
    #[RespondsWithProblem(404, 'member_not_found', 'The Tenant has no Member with this `member_id`.')]
    public function index(string $member, MemberAddresses $addresses): AnonymousResourceCollection
    {
        return AddressResource::collection($addresses->of(SignedInMember::find($member)));
    }

    /**
     * Add an address
     *
     * Their first address is their primary; `primary: true` makes a later one their primary instead.
     *
     * @param  string  $member  The `sub` of the customer's Member Token.
     */
    #[RespondsWithProblem(404, 'member_not_found', 'The Tenant has no Member with this `member_id`.')]
    #[RespondsWithProblem(409, 'too_many_addresses', 'The Member keeps 10 addresses already.')]
    public function store(string $member, AddressRequest $request, MemberAddresses $addresses): JsonResponse
    {
        $added = $addresses->add(SignedInMember::find($member), $request->validated(), $request->boolean('primary'), ConsumerClient::of($request)->consentSource());

        return (new AddressResource($added))->response()->setStatusCode(201);
    }

    /**
     * Change an address
     *
     * Replaces its fields with those sent. `primary: true` makes it their primary; a primary stays one until another
     * is made so.
     *
     * @param  string  $member  The `sub` of the customer's Member Token.
     * @param  string  $address  The address's `id`.
     */
    #[RespondsWithProblem(404, 'member_not_found', 'The Tenant has no Member with this `member_id`.')]
    #[RespondsWithProblem(404, 'address_not_found', 'The Member has no address with this `id`.')]
    public function update(string $member, string $address, AddressRequest $request, MemberAddresses $addresses): AddressResource
    {
        return new AddressResource($addresses->update(SignedInMember::find($member), $address, $request->validated(), $request->boolean('primary'), ConsumerClient::of($request)->consentSource()));
    }

    /**
     * Remove an address
     *
     * When it was their primary, their newest other address becomes their primary.
     *
     * @param  string  $member  The `sub` of the customer's Member Token.
     * @param  string  $address  The address's `id`.
     */
    #[RespondsWithProblem(404, 'member_not_found', 'The Tenant has no Member with this `member_id`.')]
    #[RespondsWithProblem(404, 'address_not_found', 'The Member has no address with this `id`.')]
    public function destroy(string $member, string $address, Request $request, MemberAddresses $addresses): Response
    {
        $addresses->remove(SignedInMember::find($member), $address, ConsumerClient::of($request)->consentSource());

        return response()->noContent();
    }
}
