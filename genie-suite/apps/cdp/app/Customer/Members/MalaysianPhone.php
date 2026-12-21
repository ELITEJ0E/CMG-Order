<?php

namespace App\Customer\Members;

/**
 * A Member's phone. Normalisation is ADR-013's, the same as dbt's `normalize_malaysian_phone`: keep the digits, and
 * a leading 0 becomes 60. A Member's phone must also be a Malaysian mobile, since their messages go to it.
 */
final class MalaysianPhone
{
    /**
     * `012-345 6789` and `+60 12 345 6789` give `60123456789`; null when there are no digits.
     */
    public static function normalize(string $phone): ?string
    {
        $digits = preg_replace('/\D/', '', $phone);

        if ($digits === '' || $digits === null) {
            return null;
        }

        return str_starts_with($digits, '0') ? '60'.substr($digits, 1) : $digits;
    }

    /**
     * The normalised number when it is a Malaysian mobile (601 and 8 or 9 more digits), else null.
     */
    public static function mobile(string $phone): ?string
    {
        $digits = self::normalize($phone);

        return $digits !== null && preg_match('/^601\d{8,9}$/', $digits) === 1 ? $digits : null;
    }

    /**
     * A stored number as shown and sent to POS: `+60123456789`.
     */
    public static function e164(string $digits): string
    {
        return '+'.$digits;
    }

    /**
     * A normalised mobile as staff read it: `60123456789` gives `+60 12-345 6789`, `601123456789` `+60 11-2345 6789`.
     */
    public static function display(string $digits): string
    {
        $local = substr($digits, 2);

        return '+60 '.substr($local, 0, 2).'-'.substr($local, 2, -4).' '.substr($local, -4);
    }

    /** A phone shown or kept without its digits, e.g. `••• 6789`. */
    public static function mask(string $phone): string
    {
        return '••• '.substr($phone, -4);
    }
}
