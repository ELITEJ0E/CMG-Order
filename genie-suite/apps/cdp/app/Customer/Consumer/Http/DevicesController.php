<?php

namespace App\Customer\Consumer\Http;

use App\Customer\Push\PushDevices;
use App\Http\Api\ApiProblem;
use App\Http\Api\RespondsWithProblem;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\Response;

/**
 * The phones a signed-in Member uses the app on, for push (slice 9c, D7, D20), the mobile app's only.
 */
#[Group('Devices', 'The phones a signed-in Member uses the app on, for push notifications: the mobile app\'s backend only (the mini program gets `403 devices_app_only`). Send a phone\'s token at each sign-in, whenever the provider gives the app a new one, and about once a month in the background: a phone that has not sent it for 60 days gets no push until it does. Name the Member by the `sub` of their Member Token.', weight: 3)]
final class DevicesController
{
    /**
     * Register the phone's push token
     *
     * Records the token of the phone the Member is signed in on, and makes it active: push reaches the Member on every
     * active phone where they allow it (`consent.push`). A phone that was signed in as another Member moves to this
     * one. Send it again at each sign-in, on a new token, and monthly in the background, which keeps the phone active.
     *
     * @param  string  $member  The `sub` of the customer's Member Token.
     * @param  string  $device  The app's own ID for the phone, the same on every request from it: up to 100 visible ASCII characters.
     */
    #[RespondsWithProblem(404, 'member_not_found', 'The Tenant has no Member with this `member_id`.')]
    public function register(string $member, string $device, RegisterDeviceRequest $request, PushDevices $devices): Response
    {
        $devices->register(
            SignedInMember::find($member),
            self::deviceId($device),
            $request->platform(),
            $request->provider(),
            $request->string('token')->value(),
            $request->environment(),
        );

        return response()->noContent();
    }

    /**
     * Sign the phone out
     *
     * The Member signed out of the app on the phone: it gets no push until someone signs in on it again. A phone that
     * is not theirs, or not known, is left as it is.
     *
     * @param  string  $member  The `sub` of the customer's Member Token.
     * @param  string  $device  The app's own ID for the phone.
     */
    #[RespondsWithProblem(404, 'member_not_found', 'The Tenant has no Member with this `member_id`.')]
    public function signOut(string $member, string $device, PushDevices $devices): Response
    {
        $devices->signOut(SignedInMember::find($member), self::deviceId($device));

        return response()->noContent();
    }

    /**
     * @throws ApiProblem
     */
    private static function deviceId(string $device): string
    {
        if (preg_match('/^[\x21-\x7E]{1,100}$/', $device) !== 1) {
            throw new ApiProblem(400, 'invalid_request', 'The device ID is 1 to 100 visible ASCII characters.');
        }

        return $device;
    }
}
