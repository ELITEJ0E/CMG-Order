<?php

namespace App\Http\Terminal;

use App\Devices\Pairing;
use App\Http\Api\RequireIdempotencyKey;
use App\Http\Api\RespondsWithProblem;
use Dedoc\Scramble\Attributes\HeaderParameter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;

final class PairDeviceController
{
    /**
     * Pair this device.
     *
     * Trades a one-time pairing code from the Back Office for a device token, which signs every other terminal call.
     * The code works once, for 10 minutes. A retry of the same request (the same `Idempotency-Key` and body) before the
     * code expires answers again with a new token for the same device, and the token before it stops working; any
     * other use of a used code is `pairing_code_invalid`. Tightly rate limited: it is the terminal API's only way in
     * without a token.
     */
    #[HeaderParameter(RequireIdempotencyKey::HEADER, 'Unique per pairing, reused on every retry of it (a UUID is best).', required: true, type: 'string', example: '0193b1f2-4c1e-7d2a-9f00-5b6c7d8e9f01')]
    #[RespondsWithProblem(400, 'invalid_request', 'The `Idempotency-Key` header is missing or malformed.')]
    #[RespondsWithProblem(403, 'pos_not_entitled', 'The code\'s Tenant no longer has the POS.')]
    #[RespondsWithProblem(422, 'pairing_code_invalid', 'The code is wrong, expired or already used, or its counter or outlet was deactivated.')]
    #[RespondsWithProblem(422, 'counter_has_device', 'The counter has an active device: the Back Office revokes it first.')]
    #[RespondsWithProblem(503, 'service_unavailable', 'The POS cannot check the Tenant with Keycloak just now. Retry with backoff.')]
    public function __invoke(Request $request, Pairing $pairing): JsonResponse
    {
        $key = RequireIdempotencyKey::keyFrom($request);
        $data = $request->validate([
            /**
             * As shown in the Back Office; any case, spaces and hyphens ignored.
             *
             * @example 7KXM4QPA
             */
            'code' => ['required', 'string', 'max:20'],
            /**
             * What to call the device in the Back Office.
             *
             * @example Counter 1 tablet
             */
            'name' => ['required', 'string', 'max:100'],
            /** @example android */
            'platform' => ['required', 'string', 'max:50'],
            /** @example 1.0.0 */
            'app_version' => ['required', 'string', 'max:50'],
        ]);

        $paired = $pairing->pair($data['code'], hash('sha256', $key."\n".$request->getContent()), Arr::only($data, ['name', 'platform', 'app_version']));

        return (new PairedDeviceResource($paired))->response()
            ->setStatusCode(201)
            ->withHeaders($paired->replayed ? [RequireIdempotencyKey::REPLAYED_HEADER => 'true'] : []);
    }
}
