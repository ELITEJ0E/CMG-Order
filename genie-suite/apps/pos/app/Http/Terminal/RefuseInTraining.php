<?php

namespace App\Http\Terminal;

use App\Devices\CurrentDevice;
use App\Http\Api\ApiProblem;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Refuses a call with a real effect from a device in training mode (B15; kept in B15r: the server still knows the
 * device's mode): closing the business day, the floor, the
 * till's 86, a table's lease, and the member lookup and sign-up. A backstop: the app hides them in training. After
 * AuthenticateDevice, which found the device.
 */
final class RefuseInTraining
{
    /**
     * @throws ApiProblem 409 `training_mode`
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (app(CurrentDevice::class)->get()->training_session_id !== null) {
            throw new ApiProblem(409, 'training_mode', 'This counter is in training mode: end training first.');
        }

        return $next($request);
    }
}
