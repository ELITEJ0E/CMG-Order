<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Support\Header;
use Symfony\Component\HttpFoundation\Response;

/**
 * Opening or closing a detail slide-in is a partial visit to the page under
 * it for the shared `preview` prop alone (`PREVIEW_VISIT`). That prop depends on
 * the URL's `preview` and filters only, never on the page, so the visit is
 * answered here without running the page's controller, whose figures Inertia
 * would compute and then drop. On My Dashboard that is most of the wait.
 *
 * Attach it after the routes' other middleware (auth, `RequireCdp`), so a
 * preview visit passes the same checks the page does.
 */
final class ServesPreviewVisits
{
    public function handle(Request $request, Closure $next): Response
    {
        $component = $request->header(Header::PARTIAL_COMPONENT);

        if (
            $request->isMethod('GET')
            && $request->hasHeader(Header::INERTIA)
            && is_string($component) && $component !== ''
            && $request->header(Header::PARTIAL_ONLY) === 'preview'
            && ! $request->hasHeader(Header::PARTIAL_EXCEPT)
        ) {
            return Inertia::render($component)->toResponse($request);
        }

        return $next($request);
    }
}
