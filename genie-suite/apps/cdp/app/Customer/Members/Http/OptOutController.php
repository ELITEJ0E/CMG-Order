<?php

namespace App\Customer\Members\Http;

use App\Customer\Members\Member;
use App\Customer\Members\OptOuts;
use App\Customer\SignIn\MemberTokens;
use App\Models\Tenant;
use App\Tenancy\CurrentTenant;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * The opt-out page (slices 9b and 9d, ADR-033 and ADR-037): a Member stops marketing on every channel at their Tenant,
 * is told so, and can opt back in. Two ways in, neither with a session or a CSRF check, as each carries its own proof:
 *
 * - **The link in every marketing SMS,** `/o/{code}`. A GET changes nothing: its page asks, and only its *Opt out*
 *   button posts the opt-out (D3), so a link preview or a virus scanner, which opens links but presses no buttons, opts
 *   no one out.
 * - **The mini program,** which posts the Member's token to `/o` in the body, never in the URL, as it lasts hours. A
 *   GET, or a token the CDP did not issue, gets the page that says the link no longer works.
 *
 * The page names the Tenant and nothing of the Member's. Its *Opt in again* form carries the Member's code in its
 * action, never in the browser's address (D9).
 */
final class OptOutController
{
    public function __construct(private OptOuts $optOuts) {}

    /**
     * `GET|POST /o`: the mini program's way in, with the Member Token.
     */
    public function token(Request $request, MemberTokens $tokens): Response
    {
        $token = $request->isMethod('post') ? $request->post('member_token') : null;
        $named = is_string($token) ? $tokens->verify($token) : null;

        if ($named === null) {
            return $this->invalid(__('Open it again from the mini program.'), 403);
        }

        return $this->optOutNamed($named['tenant_id'], $named['member_id']);
    }

    /**
     * `GET /o/{code}`: the SMS link. It shows the form that opts out, sent by the page's script at once (D3).
     */
    public function show(string $code): Response
    {
        $named = $this->optOuts->named($code);

        if ($named === null) {
            return $this->invalid(__('Check that you opened the whole link from your SMS.'), 404);
        }

        return $this->page('confirm', $named['tenant_id'], $code);
    }

    /**
     * `POST /o/{code}`: opts the Member out. Doing it again changes nothing.
     */
    public function optOut(string $code): Response
    {
        $named = $this->optOuts->named($code);

        if ($named === null) {
            return $this->invalid(__('Check that you opened the whole link from your SMS.'), 404);
        }

        return $this->optOutNamed($named['tenant_id'], $named['member_id']);
    }

    /**
     * `POST /o/{code}/opt-in`: turns back on what the page turned off (D7). A deleted Member has nothing to restore.
     */
    public function optIn(string $code): Response
    {
        $named = $this->optOuts->named($code);

        if ($named === null) {
            return $this->invalid(__('Check that you opened the whole link from your SMS.'), 404);
        }

        $restored = CurrentTenant::run($named['tenant_id'], function () use ($named): ?bool {
            $member = Member::query()->find($named['member_id']);

            return $member === null ? null : $this->optOuts->optIn($member);
        });

        return match ($restored) {
            null => $this->page('opted_out', $named['tenant_id'], null),
            true => $this->page('opted_in', $named['tenant_id'], $code),
            false => $this->page('nothing_to_restore', $named['tenant_id'], $code),
        };
    }

    private function optOutNamed(int $tenantId, string $memberId): Response
    {
        $code = CurrentTenant::run($tenantId, function () use ($memberId): ?string {
            // A Member deleted since (slice 14) has no consent left to withdraw, nor any to restore.
            $member = Member::query()->find($memberId);

            if ($member === null) {
                return null;
            }

            $this->optOuts->optOut($member);

            return $member->opt_out_code;
        });

        return $this->page('opted_out', $tenantId, $code);
    }

    /**
     * @param  'confirm'|'opted_out'|'opted_in'|'nothing_to_restore'  $state
     * @param  string|null  $code  the Member's, for the page's next form; null when there is nothing to offer
     */
    private function page(string $state, int $tenantId, ?string $code): Response
    {
        $brand = (string) Tenant::query()->whereKey($tenantId)->value('name');

        return $this->view(['state' => $state, 'brand' => $brand, 'code' => $code, 'hint' => null], 200);
    }

    private function invalid(string $hint, int $status): Response
    {
        return $this->view(['state' => 'invalid', 'brand' => null, 'code' => null, 'hint' => $hint], $status);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function view(array $data, int $status): Response
    {
        return response()->view('opt-out', $data, $status)->withHeaders([
            'Cache-Control' => 'no-store',
            'Referrer-Policy' => 'no-referrer',
            'X-Robots-Tag' => 'noindex',
        ]);
    }
}
