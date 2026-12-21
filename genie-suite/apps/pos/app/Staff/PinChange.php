<?php

namespace App\Staff;

use App\Domain\Staff\Pin;
use App\Domain\Staff\PinHash;
use App\Http\Api\ApiProblem;
use App\Models\Staff;
use Illuminate\Support\Facades\DB;
use SensitiveParameter;

/**
 * A staff member changing their own PIN on a device (g05), which needs their current PIN. The server counts wrong
 * current PINs per staff member, across devices: the fifth locks changing the PIN for 5 minutes. A right one, or the
 * Back Office setting the PIN, starts the count again.
 */
final class PinChange
{
    public const MAX_FAILURES = 5;

    public const LOCK_MINUTES = 5;

    /**
     * @throws ApiProblem 422 `pin_incorrect` (with `tries_left`), 429 `pin_change_locked` (with `Retry-After`)
     */
    public function change(Staff $staff, #[SensitiveParameter] string $currentPin, Pin $newPin): Staff
    {
        // The count is written whatever the outcome, so the refusal is thrown once the transaction has committed.
        [$staff, $refusal] = DB::transaction(function () use ($staff, $currentPin, $newPin): array {
            $staff = Staff::query()->whereKey($staff->id)->lockForUpdate()->firstOrFail();

            if ($staff->pin_locked_until?->isFuture()) {
                return [$staff, self::locked($staff)];
            }

            if (! PinHash::check($currentPin, $staff->pin_hash)) {
                $failures = $staff->pin_failures + 1;

                if ($failures >= self::MAX_FAILURES) {
                    $staff->forceFill(['pin_failures' => 0, 'pin_locked_until' => now()->addMinutes(self::LOCK_MINUTES)])->save();

                    return [$staff, self::locked($staff)];
                }

                $staff->forceFill(['pin_failures' => $failures])->save();

                return [$staff, new ApiProblem(422, 'pin_incorrect', 'The current PIN is not right.', [
                    'tries_left' => self::MAX_FAILURES - $failures,
                    'errors' => ['current_pin' => ['The current PIN is not right.']],
                ])];
            }

            $staff->setPin($newPin);
            $staff->save();

            return [$staff, null];
        });

        if ($refusal !== null) {
            throw $refusal;
        }

        return $staff;
    }

    private static function locked(Staff $staff): ApiProblem
    {
        $seconds = max(1, (int) ceil(now()->diffInSeconds($staff->pin_locked_until)));

        return new ApiProblem(429, 'pin_change_locked', 'Too many wrong PINs: changing this PIN is locked for a few minutes, or until the Back Office sets it.', headers: ['Retry-After' => (string) $seconds]);
    }
}
