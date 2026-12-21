<?php

namespace App\Customer\Otp;

use App\Customer\Members\MalaysianPhone;
use Illuminate\Contracts\Foundation\Application;
use LogicException;

/**
 * Test Phones (ADR-030): phones listed for one environment (`cdp.otp.test_phones`), each with a fixed code, so an
 * integration signs in and spends points without a real phone. OtpChallenges sends them nothing and does not rate
 * limit them. Never in production: the app refuses to start with any (AppServiceProvider::boot).
 */
final class TestPhones
{
    /**
     * @throws LogicException in production with any Test Phone, or with one that is not a Malaysian mobile and a
     *                        6-digit code
     */
    public static function ensureAllowed(Application $app): void
    {
        if ($app->isProduction() && config('cdp.otp.test_phones') !== []) {
            throw new LogicException('Test Phones are never allowed in production: empty OTP_TEST_PHONES.');
        }

        self::all();
    }

    /**
     * The fixed code of a Test Phone, or null for any other phone.
     *
     * @param  string  $phone  normalised
     */
    public static function codeFor(string $phone): ?string
    {
        return self::all()[$phone] ?? null;
    }

    /**
     * @return array<string, string> the normalised phone => its code
     */
    private static function all(): array
    {
        $phones = [];

        foreach ((array) config('cdp.otp.test_phones') as $phone => $code) {
            $mobile = MalaysianPhone::mobile((string) $phone);

            if ($mobile === null || preg_match('/^\d{6}$/', (string) $code) !== 1) {
                throw new LogicException("Test Phone {$phone} needs to be a Malaysian mobile with a 6-digit code, as +60100000001=123456.");
            }

            $phones[$mobile] = (string) $code;
        }

        return $phones;
    }
}
