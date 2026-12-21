<?php

namespace App\Customer\Vouchers;

use App\Customer\Changes\ChangeArea;
use App\Customer\Changes\ChangeLog;
use App\Customer\CustomerDatabase;

/**
 * The current Tenant's Voucher settings for the rest of the CDP (ADR-041): staff read and change them on the Voucher
 * settings page. Holds read whether a discount goes with a POS promotion, the points ledger whether cash vouchers earn,
 * and Automations whom to alert when a Voucher's cap leaves Members out.
 */
final class VoucherSettings
{
    public function __construct(private readonly ChangeLog $log) {}

    /**
     * @return array{with_promotions: bool, points_on_cash_vouchers: bool, alert_emails: list<string>}
     */
    public function get(): array
    {
        $row = TenantVoucherSettings::query()->first();

        return [
            'with_promotions' => (bool) $row?->with_promotions,
            'points_on_cash_vouchers' => (bool) $row?->points_on_cash_vouchers,
            'alert_emails' => array_values($row?->alert_emails ?? []),
        ];
    }

    public function withPromotions(): bool
    {
        return $this->get()['with_promotions'];
    }

    public function pointsOnCashVouchers(): bool
    {
        return $this->get()['points_on_cash_vouchers'];
    }

    /**
     * @return list<string>
     */
    public function alertEmails(): array
    {
        return $this->get()['alert_emails'];
    }

    /**
     * Saves them, with what changed in the Change Log (HITL 64).
     *
     * @param  list<string>  $alertEmails
     */
    public function save(bool $withPromotions, bool $pointsOnCashVouchers, array $alertEmails, int $userId): void
    {
        CustomerDatabase::transaction(function () use ($withPromotions, $pointsOnCashVouchers, $alertEmails, $userId): void {
            TenantVoucherSettings::query()->lockForUpdate()->first();
            $before = $this->get();
            $after = [
                'with_promotions' => $withPromotions,
                'points_on_cash_vouchers' => $pointsOnCashVouchers,
                'alert_emails' => array_values(array_unique($alertEmails)),
            ];

            TenantVoucherSettings::query()->updateOrCreate([], [...$after, 'updated_by' => $userId]);

            $changes = array_filter(
                array_map(fn (string $field): array => [$before[$field], $after[$field]], array_combine(array_keys($after), array_keys($after))),
                fn (array $values): bool => $values[0] !== $values[1],
            );

            if ($changes !== []) {
                $this->log->record($userId, ChangeArea::Vouchers, 'voucher_settings.update', ['voucher_settings'], $changes);
            }
        });
    }
}
