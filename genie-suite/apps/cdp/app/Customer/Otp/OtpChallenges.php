<?php

namespace App\Customer\Otp;

use App\Customer\CustomerDatabase;
use App\Customer\Members\Member;
use App\Http\Api\ApiProblem;
use App\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Sends one-time codes to phones and checks them (ADR-030). A code is 6 digits, lasts 5 minutes, works
 * once and allows 5 tries; a new challenge for the same phone and purpose ends the open one. A right code proves the
 * phone, so its Member's phone is recorded as verified.
 *
 * Sending is limited per phone (3 in 10 minutes, 10 a day) and per device (10 an hour), and checking per device (20
 * an hour), with the device from `Genie-Device-Id`. A limit answers `429 rate_limited`. A Test Phone gets its fixed
 * code, is sent nothing, and is not limited.
 */
final class OtpChallenges
{
    public const TTL_MINUTES = 5;

    public const MAX_ATTEMPTS = 5;

    /** [max, seconds] for each limit. */
    private const SENDS_PER_PHONE = [[3, 600], [10, 86_400]];

    private const SENDS_PER_DEVICE = [[10, 3_600]];

    private const CHECKS_PER_DEVICE = [[20, 3_600]];

    public function __construct(private readonly OtpSender $sender, private readonly CurrentTenant $tenant) {}

    /**
     * Sends a code authorising the action to the phone.
     *
     * @param  string  $phone  normalised (MalaysianPhone::mobile)
     * @param  Member|null  $member  the phone's Member, if it is one's
     *
     * @throws ApiProblem when a limit is reached
     */
    public function issue(string $phone, ?Member $member, OtpPurpose $purpose, string $deviceId): OtpChallenge
    {
        $fixed = TestPhones::codeFor($phone);
        $limits = $fixed !== null ? [] : [
            ...$this->limits("send:phone:{$phone}", self::SENDS_PER_PHONE),
            ...$this->limits("send:device:{$deviceId}", self::SENDS_PER_DEVICE),
        ];
        $this->enforce($limits);

        $code = $fixed ?? str_pad((string) random_int(0, 999_999), 6, '0', STR_PAD_LEFT);
        $challenge = CustomerDatabase::transaction(function () use ($phone, $member, $purpose, $code): OtpChallenge {
            OtpChallenge::query()
                ->where('phone', $phone)
                ->where('purpose', $purpose)
                ->whereNull('used_at')
                ->update(['used_at' => now()]);

            $challenge = new OtpChallenge([
                'phone' => $phone,
                'member_id' => $member?->id,
                'purpose' => $purpose,
                'expires_at' => now()->addMinutes(self::TTL_MINUTES),
                'created_at' => now(),
            ]);
            $challenge->id = (string) Str::uuid7();
            $challenge->code_hash = self::hash($challenge->id, $code);
            $challenge->save();

            return $challenge;
        });

        $this->hit($limits);

        if ($fixed === null) {
            $this->sender->send($phone, $code, $challenge);
        }

        return $challenge;
    }

    /**
     * Uses the challenge's code, once. A wrong code takes one of its tries, so call this outside any transaction:
     * the try is counted when it commits.
     *
     * @throws ApiProblem `422 otp_invalid` for a wrong code; `409 otp_expired` when the challenge cannot be used
     */
    public function verify(string $challengeId, string $code, OtpPurpose $purpose, string $deviceId): OtpChallenge
    {
        $limits = $this->limits("check:device:{$deviceId}", self::CHECKS_PER_DEVICE);
        $this->enforce($limits);
        $this->hit($limits);

        $challenge = CustomerDatabase::transaction(function () use ($challengeId, $code, $purpose): OtpChallenge {
            $challenge = Str::isUuid($challengeId) ? OtpChallenge::query()->lockForUpdate()->find($challengeId) : null;

            if ($challenge === null || $challenge->purpose !== $purpose || ! $challenge->isOpen()) {
                throw new ApiProblem(409, 'otp_expired', 'The code expired, was used, ran out of tries or was replaced. Ask for a new one.');
            }

            if (! hash_equals($challenge->code_hash, self::hash($challenge->id, $code))) {
                $challenge->forceFill(['attempts' => $challenge->attempts + 1])->save();

                // Refused once the transaction commits, so the try is counted.
                return $challenge;
            }

            $challenge->forceFill(['used_at' => now()])->save();

            // The phone is proven, if it is still the Member's. Not a profile edit, so `updated_at` stays.
            if ($challenge->member_id !== null) {
                Member::withoutTimestamps(fn () => Member::query()->whereKey($challenge->member_id)->where('phone', $challenge->phone)->update(['phone_verified_at' => now()]));
            }

            return $challenge;
        });

        if ($challenge->used_at === null) {
            $left = self::MAX_ATTEMPTS - $challenge->attempts;

            throw new ApiProblem(422, 'otp_invalid', $left > 0 ? 'The code is wrong.' : 'The code is wrong, and has no tries left. Ask for a new one.', ['attempts_left' => $left]);
        }

        return $challenge;
    }

    private static function hash(string $challengeId, string $code): string
    {
        return hash_hmac('sha256', "{$challengeId}:{$code}", (string) config('app.key'));
    }

    /**
     * @param  list<array{int, int}>  $rules
     * @return list<array{string, int, int}> [key, max, seconds]
     */
    private function limits(string $subject, array $rules): array
    {
        return array_map(fn (array $rule): array => ["otp:{$this->tenant->id()}:{$subject}:{$rule[1]}", $rule[0], $rule[1]], $rules);
    }

    /**
     * @param  list<array{string, int, int}>  $limits
     *
     * @throws ApiProblem when any is reached
     */
    private function enforce(array $limits): void
    {
        foreach ($limits as [$key, $max]) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                $wait = RateLimiter::availableIn($key);

                throw new ApiProblem(429, 'rate_limited', "Too many codes for this phone or device. Retry after {$wait} seconds.", headers: ['Retry-After' => (string) $wait]);
            }
        }
    }

    /**
     * @param  list<array{string, int, int}>  $limits
     */
    private function hit(array $limits): void
    {
        foreach ($limits as [$key, , $seconds]) {
            RateLimiter::hit($key, $seconds);
        }
    }
}
