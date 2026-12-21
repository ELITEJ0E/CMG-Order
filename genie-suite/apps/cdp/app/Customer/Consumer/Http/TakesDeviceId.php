<?php

namespace App\Customer\Consumer\Http;

use App\Http\Api\ApiProblem;
use Illuminate\Http\Request;

/**
 * The customer's device, from `Genie-Device-Id`, which one-time codes are limited by (slice 13b): the mini program's
 * own ID for the phone, the same on every request from it.
 *
 * @mixin Request
 */
trait TakesDeviceId
{
    public const DEVICE_HEADER = 'Genie-Device-Id';

    /**
     * @throws ApiProblem when the header is missing
     */
    public function deviceId(): string
    {
        $id = $this->headers->get(self::DEVICE_HEADER);

        if (! is_string($id) || preg_match('/^[\x21-\x7E]{1,100}$/', $id) !== 1) {
            throw new ApiProblem(400, 'invalid_request', 'Send a Genie-Device-Id header of 1 to 100 visible ASCII characters: the mini program\'s ID for the customer\'s phone.');
        }

        return $id;
    }
}
