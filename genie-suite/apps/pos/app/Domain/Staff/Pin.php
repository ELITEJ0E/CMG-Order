<?php

declare(strict_types=1);

namespace App\Domain\Staff;

use SensitiveParameter;

/**
 * A staff member's PIN: exactly 6 digits, neither one digit six times nor a straight run. It signs a staff member in
 * on a paired device and attributes what they do there; the device token is the real credential (ADR-050).
 */
final readonly class Pin
{
    public const int LENGTH = 6;

    private function __construct(public string $digits) {}

    /**
     * @throws InvalidPin
     */
    public static function fromString(#[SensitiveParameter] string $pin): self
    {
        if (preg_match('/^[0-9]{'.self::LENGTH.'}$/D', $pin) !== 1) {
            throw InvalidPin::because(PinError::NotSixDigits);
        }

        $steps = array_map(fn (int $i): int => (int) $pin[$i + 1] - (int) $pin[$i], range(0, self::LENGTH - 2));
        $step = count(array_unique($steps)) === 1 ? $steps[0] : null;

        if ($step === 0) {
            throw InvalidPin::because(PinError::AllSameDigit);
        }

        if ($step === 1 || $step === -1) {
            throw InvalidPin::because(PinError::Sequential);
        }

        return new self($pin);
    }

    /**
     * The PIN's bcrypt hash, as the POS stores it and a device checks it offline (PinHash).
     */
    public function hash(): string
    {
        return PinHash::make($this);
    }
}
