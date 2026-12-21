<?php

namespace App\Http\Terminal;

use App\Devices\CurrentDevice;
use App\Http\Api\ApiProblem;
use App\Http\Api\PinInput;
use App\Http\Api\RespondsWithProblem;
use App\Models\Staff;
use App\Staff\PinChange;
use Dedoc\Scramble\Attributes\Header;
use Dedoc\Scramble\Attributes\HeaderParameter;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\Request;

final class StaffController
{
    /**
     * The outlet's staff.
     *
     * The active staff who work at this device's outlet, by name, with what each may do and their PIN's hash: what
     * the device keeps to sign staff in offline. Send the last `ETag` in `If-None-Match` to get `304` while nothing
     * has changed.
     */
    #[HeaderParameter('If-None-Match', 'The `ETag` of the list the device holds.', type: 'string', example: '"5d41402abc4b2a76b9719d911017c592"')]
    #[Header('ETag', 'The list\'s version, for `If-None-Match`.', type: 'string', required: true)]
    #[Response(304, 'The list has not changed since the `ETag` sent.')]
    public function index(CurrentDevice $device): TerminalStaffCollection
    {
        return new TerminalStaffCollection($device->get()->outlet->staff()
            ->where('staff.active', true)
            ->orderBy('staff.name')
            ->orderBy('staff.id')
            ->get());
    }

    /**
     * Change a PIN.
     *
     * A staff member changing their own PIN, with their current one. Five wrong current PINs, on any device, lock
     * changing it for 5 minutes. Answers with the staff member as `GET /staff` lists them, with the new hash. If the
     * answer is lost, check the new PIN against the hash in a fresh `GET /staff` before trying again.
     */
    #[RespondsWithProblem(404, 'not_found', 'No active staff member of this outlet has the ID.')]
    #[RespondsWithProblem(422, 'pin_incorrect', 'The current PIN is wrong; `tries_left` says how many more before the lock.')]
    #[RespondsWithProblem(422, 'pin_not_six_digits', 'The new PIN is not exactly 6 digits.')]
    #[RespondsWithProblem(422, 'pin_all_same_digit', 'The new PIN is one digit six times.')]
    #[RespondsWithProblem(422, 'pin_sequential', 'The new PIN is a straight run of digits, up or down.')]
    #[RespondsWithProblem(429, 'pin_change_locked', 'Too many wrong current PINs: wait `Retry-After` seconds, or have the Back Office set the PIN.')]
    public function updatePin(Request $request, CurrentDevice $device, Staff $staff, PinChange $change): TerminalStaffResource
    {
        if (! $staff->active || ! $staff->outlets()->whereKey($device->get()->outlet_id)->exists()) {
            throw new ApiProblem(404, 'not_found', 'There is no such endpoint or resource.');
        }

        $data = $request->validate([
            'current_pin' => ['required', 'string'],
            /**
             * 6 digits, not one digit six times, not a straight run (resources/contracts/rules/pins.json).
             */
            'new_pin' => ['required', 'string'],
        ]);

        return new TerminalStaffResource($change->change($staff, $data['current_pin'], PinInput::from('new_pin', $data['new_pin'])));
    }
}
