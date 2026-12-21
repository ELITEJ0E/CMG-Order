<?php

namespace App\Http\Admin;

use App\Http\Api\PinInput;
use App\Http\Api\RespondsWithProblem;
use App\Models\Staff;
use Illuminate\Http\Request;

final class StaffPinController
{
    /**
     * Set a staff member's PIN.
     *
     * For a forgotten PIN: no current PIN is needed. It also ends a lock on changing the PIN on a device. Devices
     * take the new PIN at their next sync of the staff list.
     */
    #[RespondsWithProblem(422, 'pin_not_six_digits', 'The PIN is not exactly 6 digits.')]
    #[RespondsWithProblem(422, 'pin_all_same_digit', 'The PIN is one digit six times.')]
    #[RespondsWithProblem(422, 'pin_sequential', 'The PIN is a straight run of digits, up or down.')]
    public function update(Request $request, Staff $staff): StaffResource
    {
        $data = $request->validate([
            /**
             * 6 digits, not one digit six times, not a straight run (resources/contracts/rules/pins.json).
             *
             * @example 142142
             */
            'pin' => ['required', 'string'],
        ]);

        $staff->setPin(PinInput::from('pin', $data['pin']));
        $staff->save();

        return new StaffResource($staff->load('outlets'));
    }
}
