<?php

namespace App\Http\Terminal;

use App\Models\Device;
use App\Receipts\Receipts;
use App\Tenancy\PosTenants;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Who a device is: itself, where it is paired, and its Tenant; and where its e-receipts are served.
 *
 * @mixin Device
 */
final class DeviceIdentityResource extends JsonResource
{
    public static $wrap = null;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $day = $this->outlet->currentBusinessDay();

        return [
            /**
             * `last_sequence`: the sequence of the last command the server took from this device (0 before the
             * first); its next command is `last_sequence + 1`.
             */
            'device' => ['id' => $this->id, 'name' => $this->name, 'last_sequence' => $this->last_sequence],
            /**
             * The outlet the device is at. `timezone` is an IANA zone: the outlet's business day runs in it.
             */
            'outlet' => ['id' => $this->outlet->id, 'name' => $this->outlet->name, 'timezone' => $this->outlet->timezone],
            /**
             * The outlet's business day: its latest open one, else its latest (then `closed`: the device opens the
             * next); null before its first. `business_date` is the date sales are filed under.
             *
             * @var array{id: string, business_date: string, status: 'open'|'closed'}|null
             */
            'business_day' => $day === null ? null : ['id' => $day->id, 'business_date' => $day->date(), 'status' => $day->status->value],
            /**
             * The counter the device is paired to. Its orders are numbered on the device, shown with the counter's
             * `number` (T1-0421), from 1 each business day; `last_order_number` is the highest the server has for the
             * counter on `business_day` (0 for none, or with no day), so a device paired anew carries on from it.
             */
            'counter' => [
                'id' => $this->counter->id,
                'name' => $this->counter->name,
                'number' => $this->counter->number,
                'last_order_number' => $this->counter->lastOrderNumber($day?->date()),
            ],
            /** @example 3 */
            'tenant_id' => $this->tenant_id,
            /**
             * The e-receipt page with the token left off: a receipt's QR is this and the order's `receipt_token`
             * (OrderCompleted), so the device prints it offline.
             *
             * @example https://pos.example.com/r/
             */
            'receipt_base_url' => Receipts::baseUrl(),
            /**
             * Whether the Tenant has the CDP: only then does the device find, sign up and link members (B11), and
             * the member routes answer. Hide the member UI when false.
             *
             * @var bool
             */
            'members' => app(PosTenants::class)->hasCdp($this->tenant_id),
            /**
             * Whether the outlet issues full tax invoices (B14a): it has a supplier with e-invoicing on. Only then does
             * the device offer the tax invoice and send `TaxInvoiceRequested` (refused `tax_invoices_not_offered`
             * otherwise). Hide the tax invoice UI when false.
             */
            'tax_invoices' => $this->outlet->offersTaxInvoices(),
        ];
    }
}
