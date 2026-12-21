<?php

namespace App\Customer\Vouchers\Http;

use App\Customer\Vouchers\VoucherSettings;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The Tenant's Voucher settings (ADR-041), for staff with `vouchers_rewards.manage`: whether a discount voucher can be
 * used with a POS promotion, whether what cash vouchers paid earns points, and whom to email when a Voucher's cap
 * leaves an Automation's Members out.
 */
final class VoucherSettingsController
{
    public const int MAX_ALERT_EMAILS = 10;

    public function show(VoucherSettings $settings): Response
    {
        return Inertia::render('Vouchers/Settings', [
            'settings' => $settings->get(),
            'maxAlertEmails' => self::MAX_ALERT_EMAILS,
        ]);
    }

    /**
     * The settings sent, each saved as sent; one not sent keeps its saved value. The page saves a switch at once and the
     * Cap Alerts emails from their dialog (the settings view sections, SH-16), and shows its own toast with Undo, so this
     * returns to it with none.
     */
    public function update(Request $request, VoucherSettings $settings): RedirectResponse
    {
        if ($request->has('alert_emails')) {
            $request->merge(['alert_emails' => array_values(array_filter(array_map(
                fn (mixed $email): string => trim((string) $email),
                (array) $request->input('alert_emails', []),
            ), fn (string $email): bool => $email !== ''))]);
        }

        $request->validate([
            'with_promotions' => ['sometimes', 'required', 'boolean'],
            'points_on_cash_vouchers' => ['sometimes', 'required', 'boolean'],
            'alert_emails' => ['sometimes', 'array', 'max:'.self::MAX_ALERT_EMAILS],
            'alert_emails.*' => ['email', 'max:254', 'distinct:ignore_case'],
        ]);

        $saved = $settings->get();
        /** @var User $user */
        $user = $request->user();
        $settings->save(
            $request->has('with_promotions') ? $request->boolean('with_promotions') : $saved['with_promotions'],
            $request->has('points_on_cash_vouchers') ? $request->boolean('points_on_cash_vouchers') : $saved['points_on_cash_vouchers'],
            $request->has('alert_emails') ? array_values(array_map(strval(...), (array) $request->input('alert_emails'))) : $saved['alert_emails'],
            $user->id,
        );

        return back();
    }
}
