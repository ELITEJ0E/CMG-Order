<?php

namespace App\Http\Terminal;

use App\Http\Api\ApiProblem;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Tells a build of the terminal app below the minimum (config `pos.min_terminal_version`) to update. The build is the
 * `Genie-App-Version` header up to its `+`; no header is an unknown build, which passes. The route that carries the
 * sales (`sync/commands`) leaves this middleware out, so an old build's sales are never refused.
 */
final class RequireMinimumVersion
{
    public const HEADER = 'Genie-App-Version';

    /**
     * @throws ApiProblem 426 `app_update_required`
     */
    public function handle(Request $request, Closure $next): Response
    {
        $minimum = config('pos.min_terminal_version');
        $header = $request->header(self::HEADER);

        if (is_string($minimum) && $minimum !== '' && is_string($header) && $header !== ''
            && version_compare(explode('+', $header, 2)[0], $minimum, '<')) {
            throw new ApiProblem(426, 'app_update_required', 'This app is out of date: update it.', ['minimum_version' => $minimum]);
        }

        return $next($request);
    }
}
