<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\PortalHandoffToken;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Consumes a one-time handoff token (issued by the API during landing onboarding)
 * and logs the owner into the portal session. This is how a freshly onboarded
 * owner lands in the portal already authenticated.
 *
 * The token lives in the shared `genie` database, so the portal redeems it
 * directly — no API call, no dependency on API availability.
 */
class HandoffController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        $token = (string) $request->query('token', '');

        if ($token === '') {
            return redirect()->route('portal.login')
                ->withErrors(['email' => 'Invalid sign-in link.']);
        }

        $userId = PortalHandoffToken::redeemUserId($token);

        if ($userId === null) {
            return redirect()->route('portal.login')
                ->withErrors(['email' => 'This sign-in link is invalid or has expired. Please sign in.']);
        }

        $user = User::find($userId);

        if ($user === null) {
            return redirect()->route('portal.login')
                ->withErrors(['email' => 'Account not found. Please sign in.']);
        }

        Auth::login($user, remember: true);
        $request->session()->regenerate();

        return redirect()->route('portal.businesses.index')
            ->with('status', 'Welcome to Genie! Your business is ready.');
    }
}
