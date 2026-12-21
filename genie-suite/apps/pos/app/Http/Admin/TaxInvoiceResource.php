<?php

namespace App\Http\Admin;

use App\Einvoice\InvoiceKind;
use App\Http\Api\Timestamp;
use App\Models\EinvoiceOutboxRow;
use App\Models\TaxInvoice;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * An e-invoice document for the Back Office (B14a, B14c): a full, general-public or consolidated invoice, a refund
 * note, a consolidated refund note or a credit note. The list leaves the buyer out; one invoice shows it, and its steps
 * to LHDN.
 *
 * @mixin TaxInvoice
 */
final class TaxInvoiceResource extends JsonResource
{
    public static $wrap = null;

    public function __construct(TaxInvoice $invoice, private readonly bool $detail = false)
    {
        parent::__construct($invoice);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            /** @format uuid */
            'id' => $this->id,
            /** @format uuid */
            'supplier_id' => $this->supplier_id,
            /** @format uuid */
            'outlet_id' => $this->outlet_id,
            /** @format uuid */
            'order_id' => $this->order_id,
            /**
             * `invoice` (a till's request, or re-issued), `general_public_invoice` (a sale above RM 10,000 nobody asked
             * an invoice for), `consolidated_invoice` (an outlet's month), `refund_note`, `consolidated_refund_note`,
             * `credit_note`. The order is null for consolidated documents.
             */
            'kind' => $this->kind->value,
            /** A refund note's refund (the order's `refunds[].id`). */
            'refund_id' => $this->refund_id,
            /** A note's invoice. */
            'references_id' => $this->references_id,
            /**
             * Null until issued.
             *
             * @example INV-2026-00042
             */
            'number' => $this->number,
            /**
             * `requested` (waiting for the order to be paid), `issued` (numbered, on its way to LHDN), `submitted`,
             * `valid`, `invalid` (see `problem`; correct the buyer, or fix the supplier and retry), `cancelled`,
             * `withdrawn` (the order was cancelled first), `declined` (a till's request for a sale already in a
             * consolidated or general-public e-invoice, or with a re-issued invoice: see `problem`).
             */
            'status' => $this->status->value,
            /** Sen, tax included: the order's total, or the refund's. */
            'total' => $this->total,
            /** @format date-time */
            'issued_at' => Timestamp::nullable($this->issued_at),
            /** @format date-time */
            'validated_at' => Timestamp::nullable($this->validated_at),
            /** LHDN's link to the validated document (the QR's content). */
            'validation_url' => $this->validation_url,
            /** The buyer's copy (`/i/{token}`), once issued. */
            'view_url' => $this->viewUrl(),
            /**
             * Why it is invalid, stuck or declined: LHDN's code, or the POS's (`not_submitted`, `not_validated`,
             * `not_authorised`; `cancel_refused`, `cancel_window_passed`; declined: `already_consolidated`,
             * `general_public_invoice_issued`, `invoice_exists`), and LHDN's errors' codes and property paths.
             */
            'problem' => $this->problem,
            /**
             * A consolidated document's month: its first day.
             *
             * @format date
             */
            'period_start' => $this->period_start,
            /**
             * Its last day.
             *
             * @format date
             */
            'period_end' => $this->period_end,
            /** A cancellation's or a credit note's reason, as the Back Office gave it. */
            'reason' => $this->reason,
            /**
             * When LHDN said the buyer asked for it to be rejected (shown, not acted on: cancel it, or not).
             *
             * @format date-time
             */
            'rejection_requested_at' => Timestamp::nullable($this->rejection_requested_at),
            /** @format date-time */
            'cancelled_at' => Timestamp::nullable($this->cancelled_at),
            /** A consolidated invoice's orders (unreleased); null for other kinds. */
            'orders_count' => $this->kind === InvoiceKind::ConsolidatedInvoice ? $this->consolidatedOrders()->whereNull('released_at')->count() : null,
            /** A consolidated refund note's refunds; null for other kinds. */
            'refunds_count' => $this->kind === InvoiceKind::ConsolidatedRefundNote ? $this->consolidatedRefunds()->whereNull('released_at')->count() : null,
            'lhdn_uuid' => $this->lhdn_uuid,
            'submission_uid' => $this->submission_uid,
            /** @format uuid */
            'requested_by' => $this->requested_by,
            /** @format uuid */
            'approved_by' => $this->approved_by,
            /**
             * The buyer as given (personal data: shown here only); null once withdrawn. Only with one invoice.
             *
             * @var array{name: string, tin: string, id_type: string, id_value: string, sst_no: string|null, email: string|null, phone: string, address: array{line1: string, line2: string|null, line3: string|null, postcode: string, city: string, state_code: string, country_code: string}}|null
             */
            'buyer' => $this->when($this->detail, fn () => $this->buyer),
            /**
             * Its steps to LHDN, oldest first: `submit`, `poll`, `cancel`, `watch`. Only with one invoice.
             */
            'outbox' => $this->when($this->detail, fn () => $this->outboxRows()->orderBy('id')->get()->map(fn (EinvoiceOutboxRow $row) => [
                'action' => $row->action->value,
                'status' => $row->status->value,
                'attempts' => $row->attempts,
                'next_attempt_at' => Timestamp::format($row->next_attempt_at),
                'give_up_at' => Timestamp::format($row->give_up_at),
                'last_error' => $row->last_error,
                'delivered_at' => Timestamp::nullable($row->delivered_at),
            ])->all()),
            /** @format date-time */
            'created_at' => Timestamp::format($this->created_at),
            /** @format date-time */
            'updated_at' => Timestamp::format($this->updated_at),
        ];
    }
}
