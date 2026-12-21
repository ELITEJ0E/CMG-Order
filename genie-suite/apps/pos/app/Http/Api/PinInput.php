<?php

namespace App\Http\Api;

use App\Domain\Staff\InvalidPin;
use App\Domain\Staff\Pin;
use SensitiveParameter;

/**
 * A PIN from a request body, checked against the PIN rules once the body has passed validation.
 */
final class PinInput
{
    /**
     * @throws ApiProblem 422 with the rule's code (`pin_not_six_digits`, `pin_all_same_digit`, `pin_sequential`) and
     *                    the field under `errors`
     */
    public static function from(string $field, #[SensitiveParameter] string $value): Pin
    {
        try {
            return Pin::fromString($value);
        } catch (InvalidPin $invalid) {
            throw new ApiProblem(422, $invalid->errorCode(), $invalid->getMessage(), ['errors' => [$field => [$invalid->getMessage()]]]);
        }
    }
}
