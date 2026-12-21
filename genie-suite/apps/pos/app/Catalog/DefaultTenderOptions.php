<?php

namespace App\Catalog;

use App\Domain\Payment\Tender;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The tender options every Tenant starts with (B4b): the card types and e-wallets the till offered before the Back
 * Office set them, under the codes the till already sends. The e-wallets' codes are the Back Office's payment channel
 * codes where the brand is the same (`tng_ewallet`, `grabpay`, `boost`, `shopeepay`), so the Mini Program and the till
 * name an e-wallet alike in reports.
 *
 * A Tenant reaches the POS when its first outlet is made (there is no Tenants table), so App\Models\Outlet seeds them
 * then.
 */
final class DefaultTenderOptions
{
    /**
     * Code, tender, name, in the till's order; each one's place in the list is its `sort`, as the import's.
     *
     * @var list<array{0: string, 1: Tender, 2: string}>
     */
    public const OPTIONS = [
        ['visa', Tender::Card, 'Visa'],
        ['mastercard', Tender::Card, 'Mastercard'],
        ['mydebit', Tender::Card, 'MyDebit'],
        ['amex', Tender::Card, 'Amex'],
        ['tng_ewallet', Tender::EWallet, "Touch 'n Go eWallet"],
        ['grabpay', Tender::EWallet, 'GrabPay'],
        ['boost', Tender::EWallet, 'Boost'],
        ['shopeepay', Tender::EWallet, 'ShopeePay'],
        ['maybank_qr', Tender::EWallet, 'Maybank QR'],
    ];

    /**
     * Give the Tenant the defaults when it has no tender options at all, active or not: a Tenant that deactivated one
     * keeps it so when it opens another outlet. Two first outlets made at once do not race (the insert ignores a
     * code the Tenant has). The insert goes around the model events, so it raises the revisions itself.
     */
    public static function seed(int $tenantId): void
    {
        if (DB::table('tender_options')->where('tenant_id', $tenantId)->exists()) {
            return;
        }

        $now = now();
        $rows = [];
        foreach (self::OPTIONS as $sort => [$code, $tender, $name]) {
            $rows[] = [
                'id' => (string) Str::uuid7(),
                'tenant_id' => $tenantId,
                'code' => $code,
                'tender' => $tender->value,
                'name' => $name,
                'sort' => $sort,
                'active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        if (DB::table('tender_options')->insertOrIgnore($rows) > 0) {
            app(CatalogRevision::class)->touchTenant($tenantId);
        }
    }
}
