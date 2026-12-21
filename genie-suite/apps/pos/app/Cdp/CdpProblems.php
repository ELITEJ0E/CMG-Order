<?php

namespace App\Cdp;

use App\Http\Api\ApiProblem;
use Illuminate\Support\Facades\Log;

/**
 * What a till is told when its call to the CDP went wrong (B11): 503 `cdp_unavailable` when the CDP gave no usable
 * answer (the till falls back to a capture); the CDP's own answer when the till can act on it; 502 `cdp_error`, logged,
 * for one only a POS bug would cause.
 */
final class CdpProblems
{
    public static function from(CdpUnavailable|CdpRefused $exception, string $route): ApiProblem
    {
        if ($exception instanceof CdpUnavailable) {
            return new ApiProblem(503, 'cdp_unavailable', 'The CDP cannot be reached now: take the customer\'s number and consent on the order instead.');
        }

        return match (true) {
            $exception->status === 403 && $exception->errorCode === 'cdp_not_entitled' => new ApiProblem(403, 'cdp_not_entitled', 'This Tenant does not have the CDP: its devices find and link no members.'),
            $exception->status === 404 && $exception->errorCode === 'member_not_found' => new ApiProblem(404, 'member_not_found', 'No member has this mobile number.'),
            $exception->status === 422 => new ApiProblem(422, $exception->errorCode, $exception->getMessage(), $exception->errors === [] ? [] : ['errors' => $exception->errors]),
            $exception->status === 409 && $exception->errorCode === 'request_in_progress' => new ApiProblem(409, 'request_in_progress', 'The sign-up with this Idempotency-Key is still running: retry it with the same key.'),
            default => self::error($exception, $route),
        };
    }

    private static function error(CdpRefused $exception, string $route): ApiProblem
    {
        Log::error('The CDP refused a call the POS should not have made', ['cdp_route' => $route, 'cdp_status' => $exception->status, 'cdp_code' => $exception->errorCode]);

        return new ApiProblem(502, 'cdp_error', 'The CDP refused the call. The POS logged it.');
    }
}
