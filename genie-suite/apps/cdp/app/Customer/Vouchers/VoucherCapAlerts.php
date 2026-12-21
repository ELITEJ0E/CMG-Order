<?php

namespace App\Customer\Vouchers;

use App\Customer\BusinessDay;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Mail;

/**
 * Emails the Tenant's alert addresses when an Automation leaves Members out because a Voucher reached its cap
 * (ADR-041): at most once per Voucher per Malaysian day, so a large Automation does not flood the inbox. A Tenant with
 * no alert address gets none.
 */
final readonly class VoucherCapAlerts
{
    public function __construct(private VoucherSettings $settings) {}

    public function alert(Voucher $voucher, string $automationName, int $skipped): void
    {
        $emails = $this->settings->alertEmails();

        if ($skipped === 0 || $emails === []) {
            return;
        }

        try {
            VoucherCapAlert::query()->create([
                'voucher_id' => $voucher->id,
                'alerted_on' => BusinessDay::today()->toDateString(),
                'skipped' => $skipped,
                'created_at' => now(),
            ]);
        } catch (UniqueConstraintViolationException) {
            return;
        }

        Mail::to($emails)->send(new VoucherCapReached($voucher->name, $voucher->id, $automationName, $skipped, $voucher->cap_total));
    }
}
