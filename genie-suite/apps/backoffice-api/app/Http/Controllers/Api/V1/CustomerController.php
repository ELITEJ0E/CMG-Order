<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Cdp\CdpClient;
use App\Cdp\MemberTokens;
use App\Http\Controllers\Controller;
use App\Models\Business;
use Illuminate\Http\Client\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Customer sign-in for the mini program: a customer is a Member of the business's
 * Tenant in Genie's CDP, found (or signed up) by phone + a one-time code.
 *
 *   POST /v1/businesses/{business}/customer/code    { phone, device_id }
 *        → 201 { challenge_id, expires_at }
 *   POST /v1/businesses/{business}/customer/verify  { challenge_id, code, device_id, store? }
 *        → 200 { token, expires_at, signed_up, member }
 *   GET  /v1/businesses/{business}/customer/standing                         Bearer <Member Token>
 *        → 200 { member }   the Member's points and tier now (CDP contract §3.1)
 *   GET  /v1/businesses/{business}/customer/opt-out                          Bearer <Member Token>
 *        → 200 { action, field }   where the browser posts the token to stop marketing (§3.8)
 *
 * `member` is { member_id, first_name, points_available, points_balance,
 * points_name: { one, many } | null, tier: name | null, tier_perk }.
 *
 * Refusals answer { problem, message } with: 409 customers_unavailable (the
 * business is not on the CDP), 422 invalid_phone / otp_invalid (+ attempts_left),
 * 409 otp_expired, 429 rate_limited, 503 unavailable (CDP or Keycloak down), and for
 * the standing and the opt-out 401 signed_out (the token is not this Tenant's valid
 * Member Token, or its Member is gone).
 *
 * A new Member signs up with marketing consent on every channel (genie-suite ADR-023):
 * the mini program has no boxes to untick, and the Business's Terms of Service, which
 * entering the number accepts, covers the marketing. The CDP ignores consent for an
 * existing Member, so signing in again never undoes an opt-out.
 */
class CustomerController extends Controller
{
    public function __construct(private readonly CdpClient $cdp, private readonly MemberTokens $tokens)
    {
    }

    public function code(Request $request, string $business): JsonResponse
    {
        $model = $this->business($business);
        $data = $request->validate([
            'phone' => ['required', 'string', 'regex:/^\+[1-9]\d{7,14}$/'],
            'device_id' => ['required', 'string', 'regex:/^[\x21-\x7E]{1,100}$/'],
        ]);

        if (($tenant = $this->cdp->tenantFor($model)) === null) {
            return $this->refuse(409, 'customers_unavailable', 'Sign-in is not available for this store.');
        }

        $response = $this->cdp->post($tenant, 'members/otp', ['phone' => $data['phone']], $data['device_id']);

        if ($response?->status() === 201) {
            return response()->json([
                'challenge_id' => $response->json('challenge_id'),
                'expires_at' => $response->json('expires_at'),
            ], 201);
        }

        return $this->refused($response, [
            'invalid_phone' => [422, 'Enter a valid Malaysian mobile number.'],
        ]);
    }

    public function verify(Request $request, string $business): JsonResponse
    {
        $model = $this->business($business);
        $data = $request->validate([
            'challenge_id' => ['required', 'string', 'max:100'],
            'code' => ['required', 'string', 'regex:/^\d{6}$/'],
            'device_id' => ['required', 'string', 'regex:/^[\x21-\x7E]{1,100}$/'],
            'store' => ['nullable', 'string', 'max:32'],
        ]);

        if (($tenant = $this->cdp->tenantFor($model)) === null) {
            return $this->refuse(409, 'customers_unavailable', 'Sign-in is not available for this store.');
        }

        $response = $this->cdp->post($tenant, 'members/verify', [
            'challenge_id' => $data['challenge_id'],
            'code' => $data['code'],
            // The CDP records where a Member joined.
            'outlet_id' => $this->cdp->outletFor($model, $data['store'] ?? null),
            'consent' => ['sms' => true, 'email' => true, 'whatsapp' => true],
        ], $data['device_id']);

        if (in_array($response?->status(), [200, 201], true)) {
            return response()->json([
                'token' => $response->json('token'),
                'expires_at' => $response->json('expires_at'),
                'signed_up' => $response->status() === 201,
                'member' => $this->member((array) $response->json('member')),
            ]);
        }

        return $this->refused($response, [
            'otp_invalid' => [422, 'That code is incorrect.'],
            'otp_expired' => [409, 'That code has expired. Please request a new one.'],
        ]);
    }

    /**
     * The signed-in customer's points and tier, read again from the CDP: the points
     * an order earned arrive a few seconds after it is reported.
     */
    public function standing(Request $request, string $business): JsonResponse
    {
        $model = $this->business($business);

        if (($tenant = $this->cdp->tenantFor($model)) === null) {
            return $this->refuse(409, 'customers_unavailable', 'Sign-in is not available for this store.');
        }

        $token = $request->bearerToken();
        $memberId = $token !== null ? $this->tokens->member($token, $tenant) : null;
        if ($memberId === null) {
            return $this->refuse(401, 'signed_out', 'Please sign in again.');
        }

        $response = $this->cdp->get($tenant, 'members/'.rawurlencode($memberId).'/standing');

        if ($response?->status() === 200) {
            return response()->json(['member' => $this->member((array) $response->json())]);
        }
        if ($response?->status() === 404) {
            return $this->refuse(401, 'signed_out', 'Please sign in again.');
        }

        logger()->warning('CDP standing refused', ['status' => $response?->status(), 'problem' => $response?->json('code')]);

        return $this->refuse(503, 'unavailable', 'Your points are not available right now.');
    }

    /**
     * Where the customer's browser posts their Member Token to stop the Tenant's
     * marketing: the CDP's opt-out page (contract §3.8), with the form field it
     * reads. The token is checked here first, so a stale one gets the mini
     * program's own "signed out" page rather than the CDP's "link no longer works".
     * Nothing is sent to the CDP.
     */
    public function optOut(Request $request, string $business): JsonResponse
    {
        $model = $this->business($business);

        if (($tenant = $this->cdp->tenantFor($model)) === null) {
            return $this->refuse(409, 'customers_unavailable', 'Sign-in is not available for this store.');
        }

        $token = $request->bearerToken();
        if ($token === null || $this->tokens->member($token, $tenant) === null) {
            return $this->refuse(401, 'signed_out', 'Please sign in again.');
        }

        // The CDP as the phone reaches it; its page is outside the consumer API.
        return response()->json(['action' => config('cdp.public_url').'/o', 'field' => 'member_token']);
    }

    /**
     * The CDP's Member (contract §3.1), as the mini program reads it.
     *
     * @param  array<string, mixed>  $member
     * @return array<string, mixed>
     */
    private function member(array $member): array
    {
        $name = $member['points_name'] ?? null;

        return [
            'member_id' => $member['member_id'] ?? null,
            'first_name' => $member['first_name'] ?? null,
            'points_available' => (int) ($member['points_available'] ?? 0),
            'points_balance' => (int) ($member['points_balance'] ?? 0),
            'points_name' => is_array($name) && is_string($name['one'] ?? null) && is_string($name['many'] ?? null)
                ? ['one' => $name['one'], 'many' => $name['many']]
                : null,
            'tier' => $member['tier']['name'] ?? null,
            'tier_perk' => $member['tier']['perk'] ?? null,
        ];
    }

    private function business(string $slug): Business
    {
        return Business::query()->where('slug', $slug)->firstOrFail();
    }

    /**
     * Turn a CDP refusal into the API's own, so the mini program never sees the CDP's.
     *
     * @param  array<string, array{0: int, 1: string}>  $known  CDP problem => [status, message]
     */
    private function refused(?Response $response, array $known): JsonResponse
    {
        $problem = (string) $response?->json('code'); // the CDP's problem+json names it `code`

        if (isset($known[$problem])) {
            [$status, $message] = $known[$problem];

            return $this->refuse($status, $problem, $message, array_filter([
                'attempts_left' => $response->json('attempts_left'),
            ], static fn ($v) => $v !== null));
        }

        if ($response?->status() === 429) {
            return $this->refuse(429, 'rate_limited', 'Too many tries. Please wait a moment and try again.');
        }

        logger()->warning('CDP customer call refused', [
            'status' => $response?->status(),
            'problem' => $problem !== '' ? $problem : null,
        ]);

        return $this->refuse(503, 'unavailable', 'Sign-in is not available right now. Please try again.');
    }

    /** @param  array<string, mixed>  $extra */
    private function refuse(int $status, string $problem, string $message, array $extra = []): JsonResponse
    {
        return response()->json(['problem' => $problem, 'message' => $message] + $extra, $status);
    }
}
