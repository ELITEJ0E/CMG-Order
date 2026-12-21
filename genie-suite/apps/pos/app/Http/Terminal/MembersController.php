<?php

namespace App\Http\Terminal;

use App\Cdp\CdpClient;
use App\Cdp\CdpProblems;
use App\Cdp\CdpRefused;
use App\Cdp\CdpUnavailable;
use App\Cdp\LoyaltyProgrammeCache;
use App\Devices\CurrentDevice;
use App\Http\Api\RequireIdempotencyKey;
use App\Http\Api\RespondsWithProblem;
use App\Models\Staff;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

/**
 * Members at the till (B11), through the CDP: find one by mobile number, sign one up, and the programme's labels. The
 * POS passes the CDP's answers on and stores none of them: a member is linked to an order by the `MemberLinked`
 * command, and with no CDP to hand (`cdp_unavailable`) the till takes the number and consent on the order instead
 * (`MemberCaptured`). Only for a Tenant with the CDP (`members` on `GET /device`).
 */
final class MembersController
{
    /**
     * Find a member by mobile number.
     *
     * The CDP's member with the number, seen at the device's outlet: `first_name`, `tier`, the points. Keep it in the
     * device's memory only, for the ticket; link it with `MemberLinked`.
     *
     * @response array{member_id: string, first_name: string|null, tier: array{code: string, name: string, multiplier_bp: int, perk: string|null}|null, points_balance: int, points_held: int, points_available: int, points_expiring: array{points: int, on: string}|null, points_name: array{one: string, many: string}, next_tier: array{code: string, name: string, points_to_go: int}|null}
     */
    #[RespondsWithProblem(404, 'member_not_found', 'No member has the number: offer to sign one up.')]
    #[RespondsWithProblem(422, 'invalid_phone', 'The CDP does not take the number as a Malaysian mobile.')]
    #[RespondsWithProblem(403, 'cdp_not_entitled', 'The Tenant does not have the CDP.')]
    #[RespondsWithProblem(503, 'cdp_unavailable', 'The CDP cannot be reached, or did not answer in time: capture the customer on the order instead (MemberCaptured).')]
    #[RespondsWithProblem(502, 'cdp_error', 'The CDP refused a call the POS should not have made; the POS logged it.')]
    #[RespondsWithProblem(409, 'training_mode', 'The counter is in training mode: end training first.')]
    public function lookup(Request $request, CurrentDevice $device, CdpClient $cdp): JsonResponse
    {
        $data = $request->validate([
            /**
             * The mobile number as typed: the CDP reads it as a Malaysian mobile.
             *
             * @example +60123456789
             */
            'phone' => ['required', 'string', 'max:30'],
        ]);

        try {
            return new JsonResponse($cdp->lookup($device->get()->tenant_id, $data['phone'], $device->get()->outlet_id));
        } catch (CdpUnavailable|CdpRefused $exception) {
            throw CdpProblems::from($exception, 'members/lookup');
        }
    }

    /**
     * Sign up a member.
     *
     * Signs the customer up at the CDP with the consent they gave under the privacy notice, asked by `staff_id`:
     * 201 with the new member, or 200 with the member who has the number already (their consent unchanged). Then link
     * them with `MemberLinked`. Takes an `Idempotency-Key`, passed on to the CDP, so a retry signs no one up twice; the
     * POS keeps no answer of its own.
     */
    #[RespondsWithProblem(400, 'invalid_request', 'The Idempotency-Key header is missing or malformed.')]
    #[RespondsWithProblem(409, 'request_in_progress', 'A sign-up with the same Idempotency-Key is still running: retry with the same key.')]
    #[RespondsWithProblem(422, 'invalid_phone', 'The CDP does not take the number as a Malaysian mobile.')]
    #[RespondsWithProblem(403, 'cdp_not_entitled', 'The Tenant does not have the CDP.')]
    #[RespondsWithProblem(503, 'cdp_unavailable', 'The CDP cannot be reached, or did not answer in time: capture the customer on the order instead (MemberCaptured).')]
    #[RespondsWithProblem(502, 'cdp_error', 'The CDP refused a call the POS should not have made; the POS logged it.')]
    #[RespondsWithProblem(409, 'training_mode', 'The counter is in training mode: end training first.')]
    public function store(Request $request, CurrentDevice $device, CdpClient $cdp): JsonResponse
    {
        $key = RequireIdempotencyKey::keyFrom($request);
        $data = $request->validate([
            /** @example +60123456789 */
            'phone' => ['required', 'string', 'max:30'],
            'first_name' => ['nullable', 'string', 'max:100'],
            'email' => ['nullable', 'string', 'email', 'max:255'],
            /** What the customer agreed to be messaged by, each as left ticked. */
            'consent' => ['required', 'array:sms,email,whatsapp'],
            'consent.sms' => ['required', 'boolean:strict'],
            'consent.email' => ['required', 'boolean:strict'],
            'consent.whatsapp' => ['required', 'boolean:strict'],
            /**
             * The staff member who asked, signed in on the device.
             *
             * @format uuid
             */
            'staff_id' => ['required', 'uuid'],
        ]);
        $paired = $device->get();

        $asks = Staff::query()->whereKey($data['staff_id'])->where('active', true)
            ->whereHas('outlets', fn (Builder $outlets) => $outlets->whereKey($paired->outlet_id))
            ->exists();
        if (! $asks) {
            throw ValidationException::withMessages(['staff_id' => 'The staff member is not one of the outlet\'s active staff.']);
        }

        try {
            $answer = $cdp->signUp($paired->tenant_id, [
                'phone' => $data['phone'],
                'first_name' => $data['first_name'] ?? null,
                'email' => $data['email'] ?? null,
                'outlet_id' => $paired->outlet_id,
                'consent' => [
                    'sms' => $data['consent']['sms'],
                    'email' => $data['consent']['email'],
                    'whatsapp' => $data['consent']['whatsapp'],
                ],
                'asked_by' => ['pos_staff_id' => $data['staff_id']],
            ], self::cdpKey($paired->id, $key));
        } catch (CdpUnavailable|CdpRefused $exception) {
            throw CdpProblems::from($exception, 'members');
        }

        if ($answer->status === 201) {
            /**
             * The new member.
             *
             * @status 201
             *
             * @body array{member_id: string, first_name: string|null, tier: array{code: string, name: string, multiplier_bp: int, perk: string|null}|null, points_balance: int, points_held: int, points_available: int, points_expiring: array{points: int, on: string}|null, points_name: array{one: string, many: string}, next_tier: array{code: string, name: string, points_to_go: int}|null}
             */
            return new JsonResponse($answer->body, 201);
        }

        /**
         * The member who has the number already, their consent unchanged.
         *
         * @body array{member_id: string, first_name: string|null, tier: array{code: string, name: string, multiplier_bp: int, perk: string|null}|null, points_balance: int, points_held: int, points_available: int, points_expiring: array{points: int, on: string}|null, points_name: array{one: string, many: string}, next_tier: array{code: string, name: string, points_to_go: int}|null}
         */
        return new JsonResponse($answer->body);
    }

    /**
     * The loyalty programme.
     *
     * The Tenant's programme as the CDP has it: whether it is `active`, the points' name, the tiers, the earn rate and
     * the channels that earn. Show points at the till only for an active programme that earns on `pos`. Send the last
     * `ETag` as `If-None-Match` for a 304. Served from the POS's copy for up to 7 days while the CDP is unreachable.
     *
     * @response array{status: 'active'|'inactive', version: int, earn: array{points_per_ringgit: float, channels: list<'pos'|'mini_program'|'app'>}, tiers: list<array{code: string, name: string, rank: int, multiplier_bp: int, qualifying_points_from: int, perk: string|null}>, tier_counting: array{period: string, review: string, move_down: string}, points_name: array{one: string, many: string}, expiry: array{months: int}|null}
     */
    #[RespondsWithProblem(403, 'cdp_not_entitled', 'The Tenant does not have the CDP.')]
    #[RespondsWithProblem(503, 'cdp_unavailable', 'The CDP cannot be reached, or did not answer in time: capture the customer on the order instead (MemberCaptured).')]
    #[RespondsWithProblem(502, 'cdp_error', 'The CDP refused a call the POS should not have made; the POS logged it.')]
    public function programme(Request $request, CurrentDevice $device, LoyaltyProgrammeCache $programmes): JsonResponse|Response
    {
        try {
            $programme = $programmes->get($device->get()->tenant_id);
        } catch (CdpUnavailable|CdpRefused $exception) {
            throw CdpProblems::from($exception, 'loyalty/programme');
        }

        $headers = $programme['etag'] === null ? [] : ['ETag' => $programme['etag']];
        if ($programme['etag'] !== null && in_array($programme['etag'], $request->getETags(), true)) {
            return response()->noContent(304, $headers);
        }

        return new JsonResponse($programme['body'], 200, $headers);
    }

    /**
     * The CDP's Idempotency-Key for the device's: its own per device, so two devices' keys never meet at the CDP, and
     * the device's key is not passed on as it is.
     */
    public static function cdpKey(string $deviceId, string $key): string
    {
        return 'pos:'.hash('sha256', $deviceId."\n".$key);
    }
}
