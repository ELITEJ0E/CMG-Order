<?php

namespace App\Customer\Vouchers\Http;

use App\Customer\Messaging\TooManyTests;
use App\Customer\Vouchers\CannotIssueVoucher;
use App\Customer\Vouchers\Voucher;
use App\Customer\Vouchers\VoucherTests;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Send to Test Members on a Voucher's page (HITL 63): its copy in the Wallets of the Members whose Test Phones staff
 * ticked (K2e).
 */
final class VoucherTestsController
{
    public function store(Request $request, Voucher $voucher, VoucherTests $tests): RedirectResponse
    {
        $input = $request->validate(
            ['phones' => ['required', 'array', 'max:20'], 'phones.*' => ['integer']],
            ['phones.*' => __('Tick at least one test phone a Member has.')],
        );

        /** @var User $user */
        $user = $request->user();

        try {
            $sent = $tests->send($voucher, array_values(array_map('intval', $input['phones'])), $user);
        } catch (CannotIssueVoucher $exception) {
            throw ValidationException::withMessages(['phones' => $exception->getMessage()]);
        } catch (TooManyTests $exception) {
            throw ValidationException::withMessages(['phones' => trans_choice(
                'You have sent :limit tests this hour. Try again in :minutes minute.|You have sent :limit tests this hour. Try again in :minutes minutes.',
                $minutes = (int) ceil($exception->retryAfterSeconds / 60),
                ['limit' => VoucherTests::PER_HOUR, 'minutes' => $minutes],
            )]);
        }

        return back()->with('status', trans_choice(':voucher is in :count test Member\'s Wallet.|:voucher is in :count test Members\' Wallets.', $sent, ['voucher' => $voucher->name, 'count' => $sent]));
    }
}
