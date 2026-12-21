<?php

namespace App\Http\Middleware;

use App\I18n\LocaleId;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * The only caller of setLocale, and the only writer of the locale cookie.
 */
class LocaleCookie
{
    public function handle(Request $request, Closure $next): Response
    {
        app()->setLocale(LocaleId::fromCookie($request->cookie(LocaleId::COOKIE))->value);

        return $next($request);
    }

    public function update(Request $request): Response
    {
        $locale = LocaleId::tryParse($request->input('locale'));

        if ($locale !== null) {
            Cookie::queue(cookie()->forever(LocaleId::COOKIE, $locale->value));
        }

        return Inertia::location($this->sameOriginPrevious());
    }

    private function sameOriginPrevious(): string
    {
        $previous = url()->previous();
        $targetHost = parse_url($previous, PHP_URL_HOST);
        $appHost = parse_url((string) config('app.url'), PHP_URL_HOST);

        if (! is_string($targetHost) || $targetHost === '') {
            return $previous;
        }

        if (! is_string($appHost) || $appHost === '' || strcasecmp($targetHost, $appHost) !== 0) {
            return url('/');
        }

        return $previous;
    }
}
