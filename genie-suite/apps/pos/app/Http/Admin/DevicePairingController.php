<?php

namespace App\Http\Admin;

use App\Devices\Pairing;
use App\Http\Api\ApiProblem;
use App\Http\Api\RespondsWithProblem;
use App\Http\Api\Timestamp;
use App\Models\Counter;
use App\Models\Outlet;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class DevicePairingController
{
    /**
     * Issue a pairing code.
     *
     * A one-time code that pairs a device to the counter: shown once, typed on the device, and good for 10 minutes.
     * Only its hash is kept. A counter has one active device at most: revoke the old one first.
     */
    #[RespondsWithProblem(422, 'outlet_inactive', 'The outlet is deactivated.')]
    #[RespondsWithProblem(422, 'counter_has_device', 'The counter has an active device: revoke it first.')]
    public function store(Request $request, Outlet $outlet, Pairing $pairing): JsonResponse
    {
        $data = $request->validate([
            /**
             * An active counter of the outlet.
             *
             * @format uuid
             */
            'counter_id' => ['required', 'bail', 'uuid', Rule::exists('counters', 'id')->where('outlet_id', $outlet->id)->where('active', true)],
        ]);

        if (! $outlet->active) {
            throw new ApiProblem(422, 'outlet_inactive', 'This outlet is deactivated: no device can pair to it.');
        }

        $issued = $pairing->issue(Counter::query()->findOrFail($data['counter_id']));

        return new JsonResponse([
            /**
             * 8 characters of `23456789ABCDEFGHJKMNPQRSTUVWXYZ`. Show it once; it is not kept.
             *
             * @example 7KXM4QPA
             */
            'code' => $issued->code,
            /**
             * 10 minutes from now.
             *
             * @format date-time
             */
            'expires_at' => Timestamp::format($issued->expiresAt),
        ], 201);
    }
}
