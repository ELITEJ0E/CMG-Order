<?php

namespace App\Http\Middleware;

use App\Support\CdpAccess;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Members and Rewards are Loyalty's pages, part of the CDP: a merchant
 * without the CDP is sent to Loyalty's unlock page instead (HITL 36).
 */
class RequireCdp
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! CdpAccess::granted($request)) {
            return redirect()->route('loyalty');
        }

        return $next($request);
    }
}
