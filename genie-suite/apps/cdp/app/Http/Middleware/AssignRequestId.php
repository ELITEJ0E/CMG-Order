<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gives every request an ID: the caller's `Genie-Request-Id` when it is a UUID (Genie POS sends one), else a new
 * one. It is in the log context of the request and of the jobs it queues, and echoed on the response.
 */
final class AssignRequestId
{
    public const HEADER = 'Genie-Request-Id';

    public function handle(Request $request, Closure $next): Response
    {
        $given = $request->headers->get(self::HEADER);
        $id = is_string($given) && Str::isUuid($given) ? strtolower($given) : (string) Str::uuid();
        Context::add('request_id', $id);

        $response = $next($request);
        $response->headers->set(self::HEADER, $id);

        return $response;
    }
}
