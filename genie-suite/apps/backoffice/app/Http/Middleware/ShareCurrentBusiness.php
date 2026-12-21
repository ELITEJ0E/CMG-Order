<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\Business;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Resolves the owner's "current business" for authenticated portal requests and
 * shares it (plus the full list) with every view. The current business is the
 * tenant context the portal operates in, selectable via the header switcher.
 *
 * Resolution order:
 *   1. session('current_business_id') if it still belongs to the owner
 *   2. otherwise the owner's most recent business
 *   3. otherwise null (owner has no businesses yet)
 */
class ShareCurrentBusiness
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user !== null) {
            $businesses = $user->businesses()->orderBy('name')->get();

            $currentId = $request->session()->get('current_business_id');
            $current = $businesses->firstWhere('id', $currentId) ?? $businesses->first();

            // Keep the session in sync with what we actually resolved.
            if ($current !== null) {
                $request->session()->put('current_business_id', $current->id);
            }

            $request->attributes->set('current_business', $current);

            view()->share('ownerBusinesses', $businesses);
            view()->share('currentBusiness', $current);
        }

        return $next($request);
    }
}
