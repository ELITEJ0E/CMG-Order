<?php

namespace Genie\Auth\Http;

use Genie\Auth\Access\Product;
use Genie\Auth\Contracts\ProvisionsUsers;
use Genie\Auth\Exceptions\InvalidIdentity;
use Genie\Auth\Identity;
use Genie\Auth\Sessions\SsoSessions;
use Genie\Auth\Socialite\OidcProvider;
use Genie\Auth\Socialite\OidcProviderFactory;
use Genie\Auth\Socialite\OidcUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Laravel\Socialite\Two\InvalidStateException;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

final class SsoController
{
    public const SESSION_ID_TOKEN = 'genie_auth.id_token';

    public const SESSION_IDENTITY = 'genie_auth.identity';

    public function __construct(private readonly OidcProviderFactory $providers, private readonly SsoSessions $sessions) {}

    public function redirect(Request $request): SymfonyResponse
    {
        return self::away($request, $this->provider($request)->redirect()->getTargetUrl());
    }

    public function callback(Request $request, ProvisionsUsers $users): Response|RedirectResponse
    {
        if ($request->has('error')) {
            return $this->refused($request, $request->string('error_description', 'Sign-in was cancelled.')->toString());
        }

        try {
            /** @var OidcUser $oidcUser */
            $oidcUser = $this->provider($request)->user();
        } catch (InvalidStateException) {
            // An expired or replayed callback: start a fresh sign-in.
            return redirect()->route('genie-auth.redirect');
        }

        try {
            $identity = Identity::fromClaims([...$oidcUser->accessTokenClaims, ...$oidcUser->getRaw()], (string) config('genie-auth.client_id'));
        } catch (InvalidIdentity $exception) {
            return $this->refused($request, $exception->getMessage(), $oidcUser->idToken);
        }

        $refusal = $this->accessRefusal($identity);

        if ($refusal !== null) {
            return $this->refused($request, $refusal, $oidcUser->idToken);
        }

        try {
            $user = $users->provision($identity);
        } catch (InvalidIdentity $exception) {
            return $this->refused($request, $exception->getMessage(), $oidcUser->idToken);
        }

        Auth::guard('web')->login($user);
        $request->session()->regenerate();
        $request->session()->put(self::SESSION_ID_TOKEN, $oidcUser->idToken);
        $request->session()->put(self::SESSION_IDENTITY, $identity->toArray());
        $sid = $oidcUser->accessTokenClaims['sid'] ?? null;
        $this->sessions->start($request->session(), $identity->subject, is_string($sid) ? $sid : null);

        return redirect()->intended((string) config('genie-auth.home'));
    }

    /**
     * Sign out here, then end the Keycloak session so other Genie apps sign out on their next request.
     */
    public function logout(Request $request): SymfonyResponse
    {
        $idToken = $request->session()->get(self::SESSION_ID_TOKEN);

        $this->sessions->end($request->session());
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return self::away($request, $this->provider($request)->endSessionUrl(
            is_string($idToken) ? $idToken : null,
            url((string) config('genie-auth.post_logout_redirect')),
        ));
    }

    /**
     * Leave the app for Keycloak. An Inertia visit cannot follow a cross-origin redirect,
     * so it gets Inertia's external-location response and the browser navigates itself.
     */
    public static function away(Request $request, string $url): SymfonyResponse
    {
        if ($request->hasHeader('X-Inertia')) {
            return new Response('', 409, ['X-Inertia-Location' => $url]);
        }

        return redirect()->away($url);
    }

    /**
     * The Dashboard and the CDP need the Tenant's entitlement and at least one of the product's roles (ADR-021).
     */
    private function accessRefusal(Identity $identity): ?string
    {
        $entitlement = Product::current()->entitlement();

        if (! $identity->isEntitledTo($entitlement)) {
            return __('Your organisation does not have access to :product.', ['product' => config('app.name')]);
        }

        if ($identity->catalogueRoles() === []) {
            return __('You do not have a role in :product. Ask your administrator for access.', ['product' => config('app.name')]);
        }

        return null;
    }

    private function refused(Request $request, string $reason, ?string $idToken = null): Response
    {
        return response()->view('genie-auth::refused', [
            'reason' => $reason,
            'signOutUrl' => $this->provider($request)->endSessionUrl($idToken, url((string) config('genie-auth.post_logout_redirect'))),
        ], 403);
    }

    private function provider(Request $request): OidcProvider
    {
        return $this->providers->make($request);
    }
}
