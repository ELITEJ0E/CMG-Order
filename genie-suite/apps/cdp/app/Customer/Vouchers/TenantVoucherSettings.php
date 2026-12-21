<?php

namespace App\Customer\Vouchers;

use App\Customer\CustomerModel;
use App\Tenancy\BelongsToTenant;
use Illuminate\Support\Carbon;

/**
 * The stored row of a Tenant's Voucher settings (ADR-041). A Tenant without one has the defaults.
 *
 * @property int $id
 * @property int $tenant_id
 * @property bool $with_promotions whether a discount voucher can be used on an order with a POS promotion
 * @property bool $points_on_cash_vouchers whether what cash vouchers paid earns points and counts toward Tiers
 * @property list<string> $alert_emails who is emailed when an Automation skips Members at a Voucher's cap
 * @property int|null $updated_by
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class TenantVoucherSettings extends CustomerModel
{
    use BelongsToTenant;

    protected $table = 'voucher_settings';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'with_promotions' => 'boolean',
            'points_on_cash_vouchers' => 'boolean',
            'alert_emails' => 'array',
        ];
    }
}
