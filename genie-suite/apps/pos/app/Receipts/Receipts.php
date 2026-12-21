<?php

namespace App\Receipts;

use App\Domain\Money\Rate;
use App\Domain\Order\OrderDocument;
use App\Domain\Receipt\ReceiptContext;
use App\Domain\Receipt\ReceiptDocument;
use App\Models\Counter;
use App\Models\Order;
use App\Models\OutletSettings;
use App\Models\Staff;
use DateTimeZone;

/**
 * An order's receipt document (App\Domain\Receipt\ReceiptDocument), or one payment's (B10), with the outlet's receipt
 * settings and names as they are now. Within the order's Tenant: run it as that Tenant.
 */
final class Receipts
{
    /** The e-receipt page's URL with the token left off: what a device puts the token after for the QR. */
    public static function baseUrl(): string
    {
        return PublicPage::url('r/');
    }

    /**
     * The order's receipt, or with `$paymentId` that payment's.
     *
     * @return array<string, mixed>
     */
    public function document(Order $order, ?string $paymentId = null): array
    {
        return ReceiptDocument::of(OrderDocument::fromArray($order->document), $this->context($order), $paymentId);
    }

    public function context(Order $order): ReceiptContext
    {
        $outlet = $order->outlet;
        $settings = OutletSettings::of($outlet);
        // Who opened and closed it, and who took each payment: a payment's receipt names its own cashier.
        $staff = array_values(array_unique(array_filter([
            $order->opened_by,
            $order->closed_by,
            ...array_column($order->document['payments'] ?? [], 'staff_id'),
        ])));

        return new ReceiptContext(
            companyName: $settings->company_name,
            sstRegistrationNo: $settings->sst_registration_no,
            header: $settings->receipt_header,
            footer: $settings->receipt_footer,
            outletName: $outlet->name,
            counterName: Counter::query()->whereKey($order->counter_id)->value('name'),
            timezone: new DateTimeZone($outlet->timezone),
            serviceChargeRate: Rate::basisPoints($settings->service_charge_bp),
            taxRate: Rate::basisPoints($settings->tax_bp),
            receiptBaseUrl: self::baseUrl(),
            staffNames: Staff::query()->whereKey($staff)->pluck('short_name', 'id')->all(),
        );
    }
}
