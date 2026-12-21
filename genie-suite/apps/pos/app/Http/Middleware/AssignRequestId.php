<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gives every request an ID: the caller's `Genie-Request-Id` when it is a UUID (a device sends one, and keeps it on
 * every retry), else a new UUIDv7, which sorts by time in the logs. It is in the log context of the request and of
 * the jobs it queues, and echoed on the response, an error's included.
 */
final class AssignRequestId
{
    public const HEADER = 'Genie-Request-Id';

    public function handle(Request $request, Closure $next): Response
    {
        $given = $request->headers->get(self::HEADER);
        $id = is_string($given) && Str::isUuid($given) ? strtolower($given) : (string) Str::uuid7();
        Context::add('request_id', $id);

        $response = $next($request);
        $response->headers->set(self::HEADER, $id);

        return $response;
    }
}
