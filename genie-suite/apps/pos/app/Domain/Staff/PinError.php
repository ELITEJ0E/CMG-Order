<?php

declare(strict_types=1);

namespace App\Domain\Staff;

/** Why a PIN was refused; each value is the stable code `InvalidPin` answers with. */
enum PinError: string
{
    /** Not exactly 6 digits 0–9. */
    case NotSixDigits = 'pin_not_six_digits';
    /** Every digit the same, as 000000 (the prototype's wrong-PIN demo) or 777777. */
    case AllSameDigit = 'pin_all_same_digit';
    /** A straight run up or down, as 123456, 012345 or 654321. */
    case Sequential = 'pin_sequential';

    public function message(): string
    {
        return match ($this) {
            self::NotSixDigits => 'A PIN is exactly 6 digits.',
            self::AllSameDigit => 'A PIN cannot be one digit six times.',
            self::Sequential => 'A PIN cannot be a straight run of digits, up or down.',
        };
    }
}
