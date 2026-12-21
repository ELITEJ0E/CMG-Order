<?php

namespace App\Customer\Api;

use App\Customer\Members\MalaysianPhone;
use App\Http\Api\ApiProblem;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The `phone` of a request that looks a Member up or signs one up, by Genie POS or the mini program's backend.
 *
 * @mixin FormRequest
 */
trait TakesMemberPhone
{
    /**
     * The phone as a Member's phone is stored.
     *
     * @throws ApiProblem when it is not a Malaysian mobile: it was mistyped
     */
    public function mobile(): string
    {
        return MalaysianPhone::mobile($this->string('phone')->toString())
            ?? throw new ApiProblem(422, 'invalid_phone', 'The phone is not a Malaysian mobile number.');
    }
}
