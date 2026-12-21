<?php

namespace App\Einvoice;

use App\Domain\Einvoice\Buyer;
use App\Domain\Einvoice\ConsolidatedEntry;
use App\Domain\Einvoice\Consolidation;
use App\Domain\Einvoice\EinvoiceDocument;
use App\Domain\Einvoice\InvoiceNumber;
use App\Domain\Money\Money;
use App\Domain\Order\Commands\OrderCommand;
use App\Domain\Order\Commands\TaxInvoiceRequested;
use App\Domain\Order\Order;
use App\Domain\Order\OrderDocument;
use App\Domain\Order\OrderStatus;
use App\Domain\Refund\Refund;
use App\Domain\Refund\RefundKind;
use App\Domain\Sync\CommandEnvelope;
use App\Domain\Sync\Time;
use App\Http\Api\ApiProblem;
use App\Models\ConsolidatedOrder;
use App\Models\ConsolidatedRefund;
use App\Models\EinvoiceOutboxRow;
use App\Models\Order as OrderRow;
use App\Models\Outlet;
use App\Models\OutletSettings;
use App\Models\Supplier;
use App\Models\TaxInvoice;
use App\Outbox\OutboxStatus;
use App\Sync\ChangeFeed;
use Carbon\CarbonInterface;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;

/**
 * The server's side of tax invoices (B14a), in the order's own transaction after each accepted command:
 *
 * - a `TaxInvoiceRequested` makes the invoice's row (`requested`, the buyer encrypted), issued at once on a sold order,
 *   or declined (B14c) when the sale is already in a consolidated invoice, has a live general-public invoice or a live
 *   re-issued one: the supplier's lock taken first, so a request and the month's build never cross;
 * - an order holding a request is issued when it is sold (its `OrderCompleted`), and withdrawn when cancelled or voided
 *   first (the buyer cleared);
 * - each sale refund of an order with a live invoice (TaxInvoice::live(), by `order_id`: the till's, a re-issued or a
 *   general-public one) raises a refund note, issued at once (those made before the invoice with it).
 *
 * And for the Back Office (B14c): cancel a valid invoice within 72 hours, raise a credit note after, re-issue an order's
 * invoice once its earlier one is cancelled or credited; and for the month's build (Consolidations), the general-public
 * and consolidated documents.
 *
 * To issue is to take the supplier's next number for the series and year (Asia/Kuala_Lumpur) from its counter, locked
 * in the same transaction (a rollback returns it: no gaps), build the document (a note's waits for its invoice's UUID),
 * and queue its submission. Every change of a till's request and what follows from it puts the `tax_invoice` record on
 * the outlet's feed (never the buyer; onFeed()); the outbox's runs (DeliverEinvoices) follow.
 */
final readonly class TaxInvoices
{
    public const string YEAR_ZONE = 'Asia/Kuala_Lumpur';

    /** The statuses of a document that stands: numbered, and neither withdrawn, declined nor cancelled. */
    public const array STANDING = [InvoiceStatus::Issued, InvoiceStatus::Submitted, InvoiceStatus::Valid, InvoiceStatus::Invalid];

    public function __construct(private ChangeFeed $feed) {}

    /** Whether another tax invoice has the ID: a device-made one is refused `tax_invoice_exists`, across Tenants. */
    public function taken(string $id): bool
    {
        return TaxInvoice::query()->withoutGlobalScope('tenant')->whereKey($id)->exists();
    }

    public function follow(int $tenantId, ?Order $before, Order $after, OrderCommand $command, CommandEnvelope $envelope): void
    {
        $issued = [];
        if ($command instanceof TaxInvoiceRequested && $after->taxInvoice !== null && $before?->taxInvoice === null) {
            $invoice = $this->request($tenantId, $after, $command, $envelope);
            if ($after->status->isSold()) {
                $this->lockSupplier($invoice->supplier_id);
                $declined = $this->declined($invoice);
                if ($declined !== null) {
                    $invoice->forceFill(['status' => InvoiceStatus::Declined, 'problem' => ['code' => $declined, 'errors' => []]])->save();
                    $this->publish($invoice, $envelope->commandId);
                } else {
                    $issued = $this->issueWithNotes($invoice, $after, $envelope->commandId);
                }
            } else {
                $this->publish($invoice, $envelope->commandId);
            }
        } elseif ($after->taxInvoice !== null && ($invoice = $this->requested($tenantId, $after->taxInvoice->id)) !== null) {
            if ($after->status->isSold() && $before?->status->isSold() !== true) {
                $issued = $this->issueWithNotes($invoice, $after, $envelope->commandId);
            } elseif (in_array($after->status, [OrderStatus::Cancelled, OrderStatus::Voided], true)) {
                $invoice->forceFill(['status' => InvoiceStatus::Withdrawn, 'buyer' => null])->save();
                $this->publish($invoice, $envelope->commandId);
            }
        }

        if ($issued === []) {
            $refunds = array_values(array_filter($after->refunds, fn (Refund $refund) => $refund->kind === RefundKind::Sale && $before?->refund($refund->id) === null));
            $live = $refunds === [] ? null : TaxInvoice::query()->withoutGlobalScope('tenant')->live()
                ->where(['tenant_id' => $tenantId, 'order_id' => $after->id])->orderByDesc('issued_at')->first();
            foreach ($live === null ? [] : $refunds as $refund) {
                $issued[] = $this->refundNote($live, $after, $refund, $envelope->commandId);
            }
        }

        if ($issued !== []) {
            DeliverEinvoices::dispatch($issued[0]->supplier_id)->afterCommit();
        }
    }

    /**
     * Holds the supplier's e-invoicing until the transaction ends (B14c): the month's build, a general-public invoice,
     * a re-issue and a till's request on a sold order each take it before reading what is covered. An advisory lock,
     * not a row lock on `suppliers`, so refund notes' foreign keys are not held up for the length of a build.
     */
    public function lockSupplier(string $supplierId): void
    {
        DB::select("SELECT pg_advisory_xact_lock(hashtextextended('einvoice:' || ?, 0))", [$supplierId]);
    }

    /**
     * Whether the record goes on the outlet's feed (B14c): a till's request (`invoice`, a re-issued one too) and the
     * notes against one. General-public and consolidated documents and their notes are the supplier's books: no order
     * on a device asked for them.
     */
    public static function onFeed(TaxInvoice $invoice): bool
    {
        return match ($invoice->kind) {
            InvoiceKind::Invoice => true,
            InvoiceKind::RefundNote, InvoiceKind::CreditNote => TaxInvoice::query()->withoutGlobalScope('tenant')
                ->whereKey($invoice->references_id)->where('kind', InvoiceKind::Invoice)->exists(),
            default => false,
        };
    }

    /**
     * Asks LHDN to cancel a valid invoice (B14c) [LHDN: check 23, 24]: a full, general-public or consolidated one,
     * within `myinvois.cancel_hours` of its validation, with no note against it standing. It stays valid until LHDN
     * answers (DeliverEinvoices); then `cancelled()`.
     *
     * @throws ApiProblem 409 `not_cancellable`, `cancel_window_passed`, `has_notes`, `cancel_pending`
     */
    public function requestCancel(TaxInvoice $invoice, string $reason): void
    {
        DB::transaction(function () use ($invoice, $reason): void {
            $this->lockSupplier($invoice->supplier_id);
            $invoice->refresh();
            if ($invoice->kind->isNote() || $invoice->status !== InvoiceStatus::Valid || $invoice->validated_at === null) {
                throw new ApiProblem(409, 'not_cancellable', 'Only a valid invoice can be cancelled.');
            }
            $until = $invoice->validated_at->copy()->addHours((int) config('myinvois.cancel_hours'));
            if ($until->lte(now())) {
                throw new ApiProblem(409, 'cancel_window_passed', 'The invoice was validated more than 72 hours ago: raise a credit note instead.');
            }
            if ($invoice->notes()->withoutGlobalScope('tenant')->whereIn('status', [InvoiceStatus::Issued, InvoiceStatus::Submitted, InvoiceStatus::Valid])->exists()) {
                throw new ApiProblem(409, 'has_notes', 'A note against the invoice stands: LHDN does not cancel a document others reference.');
            }
            if ($invoice->outboxRows()->withoutGlobalScope('tenant')->where('action', OutboxAction::Cancel)->whereIn('status', [OutboxStatus::Pending, OutboxStatus::Parked])->exists()) {
                throw new ApiProblem(409, 'cancel_pending', 'A cancellation of the invoice is already on its way to LHDN.');
            }

            $invoice->forceFill(['reason' => $reason, 'problem' => null])->save();
            $this->queue($invoice, OutboxAction::Cancel, giveUpAt: $until);
            DeliverEinvoices::dispatch($invoice->supplier_id)->afterCommit();
        });
    }

    /**
     * LHDN cancelled the invoice (B14c): `cancelled`, a consolidated document's orders and refunds released for the
     * next build; a full invoice's sale goes back to the month (or General Public) once the re-issue grace is over.
     */
    public function cancelled(TaxInvoice $invoice): void
    {
        $invoice->forceFill(['status' => InvoiceStatus::Cancelled, 'cancelled_at' => now()])->save();
        ConsolidatedOrder::query()->withoutGlobalScope('tenant')->where('tax_invoice_id', $invoice->id)->whereNull('released_at')->update(['released_at' => now()]);
        ConsolidatedRefund::query()->withoutGlobalScope('tenant')->where('tax_invoice_id', $invoice->id)->whereNull('released_at')->update(['released_at' => now()]);
        $this->publish($invoice, null);
    }

    /**
     * Raises a credit note (type 02, B14c) [LHDN: check 25, 26] for what a valid full or general-public invoice still
     * stands for, once it can no longer be cancelled: the order's units its refund notes did not take back. Numbered
     * now, its document built when sent. The order is then back to the month, or to a re-issue.
     *
     * @throws ApiProblem 409 `not_creditable`, `has_notes`, `already_credited`, `nothing_to_credit`
     */
    public function creditNote(TaxInvoice $invoice, string $reason): TaxInvoice
    {
        return DB::transaction(function () use ($invoice, $reason): TaxInvoice {
            $this->lockSupplier($invoice->supplier_id);
            $invoice->refresh();
            if (! $invoice->kind->isOrderInvoice() || $invoice->status !== InvoiceStatus::Valid) {
                throw new ApiProblem(409, 'not_creditable', 'Only a valid full or general-public invoice takes a credit note.');
            }
            $notes = $invoice->notes()->withoutGlobalScope('tenant');
            if ((clone $notes)->where('kind', InvoiceKind::CreditNote)->whereIn('status', self::STANDING)->exists()) {
                throw new ApiProblem(409, 'already_credited', 'A credit note against the invoice stands already.');
            }
            if ((clone $notes)->whereIn('status', [InvoiceStatus::Issued, InvoiceStatus::Submitted])->exists()) {
                throw new ApiProblem(409, 'has_notes', 'A note against the invoice is not yet valid: its figures must be settled first.');
            }
            $order = $this->order($invoice);
            $left = EinvoiceDocument::creditable($order, $this->noted($invoice, $order));
            if ($left['units'] === [] || ! $left['bill']->total->isPositive()) {
                throw new ApiProblem(409, 'nothing_to_credit', 'Every unit of the invoice was refunded: nothing is left to credit.');
            }

            $note = (new TaxInvoice)->forceFill([
                'id' => (string) Str::uuid7(),
                'tenant_id' => $invoice->tenant_id,
                'supplier_id' => $invoice->supplier_id,
                'outlet_id' => $invoice->outlet_id,
                'order_id' => $invoice->order_id,
                'kind' => InvoiceKind::CreditNote,
                'references_id' => $invoice->id,
                'status' => InvoiceStatus::Requested,
                'buyer' => $invoice->buyer,
                'reason' => $reason,
                'total' => 0,
            ]);
            $note->save();
            $this->issue($note, $left['bill']->total->sen, null);
            DeliverEinvoices::dispatch($invoice->supplier_id)->afterCommit();

            return $note;
        });
    }

    /**
     * Issues a new full invoice for an order whose invoice was cancelled or credited (B14c) [LHDN: check 25]: as sold,
     * to the buyer the Back Office gives, under a server-made ID and the next `INV` number, with a refund note for each
     * of the order's sale refunds. A first invoice comes only from the till (the user, 2026-12-14).
     *
     * @throws ApiProblem 409 `tax_invoices_not_offered`, `order_not_sold`, `invoice_exists`, `already_consolidated`,
     *                    `nothing_to_reissue`
     */
    public function reissue(OrderRow $row, Buyer $buyer): TaxInvoice
    {
        return DB::transaction(function () use ($row, $buyer): TaxInvoice {
            $outlet = Outlet::query()->withoutGlobalScope('tenant')->findOrFail($row->outlet_id);
            if (! $outlet->offersTaxInvoices()) {
                throw new ApiProblem(409, 'tax_invoices_not_offered', 'The outlet does not offer tax invoices.');
            }
            $this->lockSupplier((string) $outlet->supplier_id);
            $order = OrderDocument::fromArray($row->document);
            if (! $order->status->isSold()) {
                throw new ApiProblem(409, 'order_not_sold', 'The order is not sold.');
            }
            $invoices = TaxInvoice::query()->withoutGlobalScope('tenant')->where(['tenant_id' => $row->tenant_id, 'order_id' => $row->id]);
            if ((clone $invoices)->live()->exists()) {
                throw new ApiProblem(409, 'invoice_exists', 'The order has an invoice that stands.');
            }
            if (self::consolidatedIn($row->id) !== null) {
                throw new ApiProblem(409, 'already_consolidated', 'The sale is in a consolidated e-invoice.');
            }
            if (! (clone $invoices)->whereIn('kind', [InvoiceKind::Invoice, InvoiceKind::GeneralPublicInvoice])->get()->contains(fn (TaxInvoice $invoice) => $invoice->isCorrected())) {
                throw new ApiProblem(409, 'nothing_to_reissue', 'The order has no cancelled or credited invoice: a first invoice comes from the till.');
            }

            $invoice = (new TaxInvoice)->forceFill([
                'id' => (string) Str::uuid7(),
                'tenant_id' => $row->tenant_id,
                'supplier_id' => $outlet->supplier_id,
                'outlet_id' => $row->outlet_id,
                'order_id' => $row->id,
                'kind' => InvoiceKind::Invoice,
                'status' => InvoiceStatus::Requested,
                'buyer' => $buyer->toArray(),
                'total' => 0,
            ]);
            $invoice->save();
            $issued = $this->issueWithNotes($invoice, $order, null);
            DeliverEinvoices::dispatch($invoice->supplier_id)->afterCommit();

            return $issued[0];
        });
    }

    /**
     * Issues a sale above the consolidation limit its own invoice to General Public (B14c) [LHDN: check 19], with a
     * refund note for each of its sale refunds. In the caller's transaction, under the supplier's lock.
     */
    public function issueGeneralPublic(OrderRow $row, string $supplierId): TaxInvoice
    {
        $invoice = (new TaxInvoice)->forceFill([
            'id' => (string) Str::uuid7(),
            'tenant_id' => $row->tenant_id,
            'supplier_id' => $supplierId,
            'outlet_id' => $row->outlet_id,
            'order_id' => $row->id,
            'kind' => InvoiceKind::GeneralPublicInvoice,
            'status' => InvoiceStatus::Requested,
            'buyer' => null,
            'total' => 0,
        ]);
        $invoice->save();

        return $this->issueWithNotes($invoice, OrderDocument::fromArray($row->document), null)[0];
    }

    /** The consolidated invoice that covers the order now (an unreleased row), or null. */
    public static function consolidatedIn(string $orderId): ?TaxInvoice
    {
        $id = ConsolidatedOrder::query()->withoutGlobalScope('tenant')->where('order_id', $orderId)->whereNull('released_at')->value('tax_invoice_id');

        return $id === null ? null : TaxInvoice::query()->withoutGlobalScope('tenant')->find($id);
    }

    /**
     * Builds the invoice's document again with its buyer corrected (the Back Office, for an invalid or requested one):
     * under the same number and issue time, back to `issued` and queued again. A requested one is only corrected.
     *
     * @param  array<string, mixed>  $buyer
     */
    public function correctBuyer(TaxInvoice $invoice, array $buyer): void
    {
        DB::transaction(function () use ($invoice, $buyer): void {
            $invoice->forceFill(['buyer' => $buyer])->save();
            // Its notes not yet sent carry the buyer too: built again when sent.
            TaxInvoice::query()->withoutGlobalScope('tenant')
                ->where(['references_id' => $invoice->id, 'status' => InvoiceStatus::Issued])
                ->each(fn (TaxInvoice $note) => $note->forceFill(['buyer' => $buyer, 'document' => null, 'document_hash' => null])->save());
            if ($invoice->status === InvoiceStatus::Requested) {
                return;
            }

            $this->compose($invoice);
            $invoice->forceFill(['status' => InvoiceStatus::Issued, 'problem' => null, 'submission_uid' => null, 'lhdn_uuid' => null, 'long_id' => null])->save();
            $this->queue($invoice, OutboxAction::Submit);
            $this->publish($invoice, null);
            DeliverEinvoices::dispatch($invoice->supplier_id)->afterCommit();
        });
    }

    /**
     * Builds and stores the document of an issued invoice or note: an invoice at issue (and at a buyer correction), a
     * note once its invoice has its LHDN UUID. An order's invoice and its notes from the order as it is now (null buyer:
     * General Public); a consolidated document from the orders or refunds it covers. The issue date is now (LHDN takes
     * a document within 72 hours of it [LHDN: check]); the number and `issued_at` stay.
     */
    public function compose(TaxInvoice $invoice, ?Order $order = null): void
    {
        $supplier = Supplier::query()->withoutGlobalScope('tenant')->findOrFail($invoice->supplier_id)->toDocument();
        $charges = OutletSettings::of(Outlet::query()->withoutGlobalScope('tenant')->findOrFail($invoice->outlet_id))->charges();
        $now = new DateTimeImmutable;
        $of = $invoice->kind->isNote() ? $invoice->invoice()->withoutGlobalScope('tenant')->firstOrFail() : null;

        if ($invoice->kind->isConsolidated()) {
            $entries = ConsolidatedEntries::for($invoice);
            $lines = Consolidation::lines($entries, $invoice->kind === InvoiceKind::ConsolidatedInvoice ? Consolidation::SALES : Consolidation::REFUNDS);
            $rounding = Money::sum(array_map(fn (ConsolidatedEntry $entry) => $entry->rounding, $entries));
            $tenders = array_merge(...array_map(fn (ConsolidatedEntry $entry) => $entry->tenders, $entries));
            $document = $of === null
                ? EinvoiceDocument::consolidated($lines, $rounding, $tenders, $charges->taxRate, $supplier, (string) $invoice->number, $now, (string) $invoice->period_start, (string) $invoice->period_end)
                : EinvoiceDocument::consolidatedRefundNote($lines, $rounding, $tenders, $charges->taxRate, $supplier, (string) $invoice->number, $now, (string) $invoice->period_start, (string) $invoice->period_end, (string) $of->number, (string) $of->lhdn_uuid);
        } else {
            $order ??= $this->order($invoice);
            $buyer = $invoice->buyer();
            if ($buyer === null && $invoice->kind === InvoiceKind::Invoice) {
                throw new LogicException("Tax invoice {$invoice->id} has no buyer.");
            }
            $document = match ($invoice->kind) {
                InvoiceKind::Invoice, InvoiceKind::GeneralPublicInvoice => EinvoiceDocument::invoice($order, $charges, $supplier, $buyer, (string) $invoice->number, $now),
                InvoiceKind::RefundNote => EinvoiceDocument::refundNote($order, $order->refund((string) $invoice->refund_id) ?? throw new LogicException("Order {$order->id} has no refund {$invoice->refund_id}."), $charges, $supplier, $buyer, (string) $invoice->number, $now, (string) $of?->number, (string) $of?->lhdn_uuid),
                InvoiceKind::CreditNote => EinvoiceDocument::creditNote($order, $this->noted($of ?? throw new LogicException('A credit note has an invoice.'), $order), $charges, $supplier, $buyer, (string) $invoice->number, $now, (string) $of->number, (string) $of->lhdn_uuid),
                default => throw new LogicException("Tax invoice {$invoice->id} is {$invoice->kind->value}."),
            };
        }

        $encoded = EinvoiceDocument::encode($document);
        $invoice->forceFill(['document' => $encoded, 'document_hash' => EinvoiceDocument::hash($encoded)])->save();
    }

    /**
     * The `tax_invoice` record the change feed carries (tax-invoice.schema.json): never the buyer.
     *
     * @return array<string, mixed>
     */
    public static function record(TaxInvoice $invoice): array
    {
        return [
            'id' => $invoice->id,
            'order_id' => $invoice->order_id,
            'kind' => $invoice->kind->value,
            'refund_id' => $invoice->refund_id,
            'number' => $invoice->number,
            'status' => $invoice->status->value,
            'total' => $invoice->total,
            'issued_at' => Time::nullable($invoice->issued_at),
            'validated_at' => Time::nullable($invoice->validated_at),
            'validation_url' => $invoice->validation_url,
            'view_url' => $invoice->viewUrl(),
            'problem' => $invoice->problem,
        ];
    }

    /**
     * Puts the invoice's record on its outlet's feed: with the command that changed it, or null for the outbox's and the
     * Back Office's. Only a record onFeed(): the supplier's own books are not.
     */
    public function publish(TaxInvoice $invoice, ?string $commandId): void
    {
        if (! self::onFeed($invoice)) {
            return;
        }

        $this->feed->append($invoice->tenant_id, $invoice->outlet_id, ChangeFeed::TAX_INVOICE, $invoice->id, self::record($invoice), $commandId);
    }

    /**
     * After an incident or a fix: puts the steps given up (`failed`) or parked back to be tried, each with a fresh time
     * to give up; one invoice's, or every one's. Returns the invoices put back.
     */
    public function retry(?string $invoiceId = null): int
    {
        $rows = EinvoiceOutboxRow::query()->withoutGlobalScope('tenant')
            ->whereIn('status', [OutboxStatus::Failed, OutboxStatus::Parked])
            ->when($invoiceId !== null, fn ($query) => $query->where('tax_invoice_id', $invoiceId))
            ->get();

        $invoices = [];
        foreach ($rows as $row) {
            DB::transaction(function () use ($row, &$invoices): void {
                $row->forceFill([
                    'status' => OutboxStatus::Pending,
                    'attempts' => 0,
                    'next_attempt_at' => now(),
                    'give_up_at' => now()->addHours($row->action->giveUpHours()),
                    'last_error' => null,
                ])->save();
                $invoice = TaxInvoice::query()->withoutGlobalScope('tenant')->findOrFail($row->tax_invoice_id);
                if ($invoice->problem !== null && $invoice->status !== InvoiceStatus::Invalid) {
                    $invoice->forceFill(['problem' => null])->save();
                    $this->publish($invoice, null);
                }
                $invoices[$invoice->id] = $invoice->supplier_id;
            });
        }

        foreach (array_unique($invoices) as $supplierId) {
            DeliverEinvoices::dispatch($supplierId);
        }

        return count($invoices);
    }

    /** Queues a step for the invoice, due after the delay; given up after the action's hours, or at `$giveUpAt`. */
    public function queue(TaxInvoice $invoice, OutboxAction $action, int $delaySeconds = 0, ?CarbonInterface $giveUpAt = null): void
    {
        (new EinvoiceOutboxRow)->forceFill([
            'tenant_id' => $invoice->tenant_id,
            'tax_invoice_id' => $invoice->id,
            'action' => $action,
            'status' => OutboxStatus::Pending,
            'attempts' => 0,
            'next_attempt_at' => now()->addSeconds($delaySeconds),
            'give_up_at' => $giveUpAt ?? now()->addSeconds($delaySeconds)->addHours($action->giveUpHours()),
        ])->save();
    }

    private function request(int $tenantId, Order $order, TaxInvoiceRequested $command, CommandEnvelope $envelope): TaxInvoice
    {
        $supplierId = Outlet::query()->withoutGlobalScope('tenant')->whereKey($order->outletId)->value('supplier_id')
            ?? throw new LogicException("Outlet {$order->outletId} has no supplier: the reducer offers no tax invoice there.");

        $invoice = (new TaxInvoice)->forceFill([
            'id' => $command->taxInvoiceId,
            'tenant_id' => $tenantId,
            'supplier_id' => $supplierId,
            'outlet_id' => $order->outletId,
            'order_id' => $order->id,
            'kind' => InvoiceKind::Invoice,
            'status' => InvoiceStatus::Requested,
            'buyer' => $command->buyer->toArray(),
            'total' => 0,
            'requested_by' => $order->taxInvoice?->requestedBy,
            'approved_by' => $order->taxInvoice?->approvedBy,
            'command_id' => $envelope->commandId,
        ]);
        $invoice->save();

        return $invoice;
    }

    /**
     * Issues the invoice, and a note for each sale refund the order had before it.
     *
     * @return list<TaxInvoice>
     */
    private function issueWithNotes(TaxInvoice $invoice, Order $order, ?string $commandId): array
    {
        $issued = [$this->issue($invoice, $order->bill->total->sen, $commandId, $order)];
        foreach ($order->refunds as $refund) {
            if ($refund->kind === RefundKind::Sale) {
                $issued[] = $this->refundNote($invoice, $order, $refund, $commandId);
            }
        }

        return $issued;
    }

    private function refundNote(TaxInvoice $invoice, Order $order, Refund $refund, ?string $commandId): TaxInvoice
    {
        $note = (new TaxInvoice)->forceFill([
            'id' => (string) Str::uuid7(),
            'tenant_id' => $invoice->tenant_id,
            'supplier_id' => $invoice->supplier_id,
            'outlet_id' => $invoice->outlet_id,
            'order_id' => $order->id,
            'refund_id' => $refund->id,
            'kind' => InvoiceKind::RefundNote,
            'references_id' => $invoice->id,
            'status' => InvoiceStatus::Requested,
            'buyer' => $invoice->buyer,
            'total' => 0,
            'requested_by' => $refund->staffId,
            'approved_by' => $refund->approvedBy,
            'command_id' => $refund->commandId,
        ]);
        $note->save();

        // Its document waits for the invoice's LHDN UUID, which it references: built when it is submitted.
        return $this->issue($note, $refund->bill?->total->sen ?? $refund->amount()->sen, $commandId);
    }

    /**
     * Numbers the invoice or note and queues it, in the caller's transaction: the year is the issue's in Malaysia, the
     * series the kind's. A buyer's copy (`view_token`) only for a document with a buyer. Every document but a note is
     * built now (from `$order` when given); a note's waits for its invoice's LHDN UUID.
     */
    public function issue(TaxInvoice $invoice, int $total, ?string $commandId, ?Order $order = null): TaxInvoice
    {
        $issuedAt = now();
        $year = (int) $issuedAt->copy()->setTimezone(new DateTimeZone(self::YEAR_ZONE))->format('Y');
        $series = $invoice->kind->series();

        $invoice->forceFill([
            'number' => InvoiceNumber::format($series, $year, $this->next($invoice->supplier_id, $series->value, $year)),
            'status' => InvoiceStatus::Issued,
            'total' => $total,
            'issued_at' => $issuedAt,
            'view_token' => $invoice->buyer === null ? null : bin2hex(random_bytes(16)),
        ])->save();
        if (! $invoice->kind->isNote()) {
            $this->compose($invoice, $order);
        }
        $this->queue($invoice, OutboxAction::Submit);
        $this->publish($invoice, $commandId);

        return $invoice;
    }

    /** The supplier's next number in the series and year: its counter row locked until the transaction ends. */
    private function next(string $supplierId, string $series, int $year): int
    {
        DB::table('einvoice_counters')->insertOrIgnore(['supplier_id' => $supplierId, 'series' => $series, 'year' => $year, 'last' => 0, 'created_at' => now(), 'updated_at' => now()]);

        return (int) DB::selectOne(
            'UPDATE einvoice_counters SET last = last + 1, updated_at = now() WHERE supplier_id = ? AND series = ? AND year = ? RETURNING last',
            [$supplierId, $series, $year],
        )->last;
    }

    /** A till's request still waiting for its order to be sold, by the order document's `tax_invoice.id`. */
    private function requested(int $tenantId, string $id): ?TaxInvoice
    {
        return TaxInvoice::query()->withoutGlobalScope('tenant')->where(['tenant_id' => $tenantId, 'id' => $id, 'status' => InvoiceStatus::Requested])->first();
    }

    /**
     * Why a till's request for a sold order is declined (B14c, call 13), or null to issue it: the sale is in a
     * consolidated invoice, has a live general-public invoice, or a live invoice the Back Office re-issued. Under the
     * supplier's lock.
     */
    private function declined(TaxInvoice $request): ?string
    {
        if (self::consolidatedIn((string) $request->order_id) !== null) {
            return 'already_consolidated';
        }
        $live = TaxInvoice::query()->withoutGlobalScope('tenant')->live()
            ->where(['tenant_id' => $request->tenant_id, 'order_id' => $request->order_id])
            ->whereKeyNot($request->id)
            ->value('kind');

        return match ($live) {
            null => null,
            InvoiceKind::GeneralPublicInvoice => 'general_public_invoice_issued',
            default => 'invoice_exists',
        };
    }

    /**
     * The sale refunds of the order with a refund note against the invoice that stands (issued to invalid): what a
     * credit note leaves out.
     *
     * @return list<Refund>
     */
    private function noted(TaxInvoice $invoice, Order $order): array
    {
        return TaxInvoice::query()->withoutGlobalScope('tenant')
            ->where(['references_id' => $invoice->id, 'kind' => InvoiceKind::RefundNote])
            ->whereIn('status', self::STANDING)
            ->pluck('refund_id')
            ->map(fn (string $id) => $order->refund($id) ?? throw new LogicException("Order {$order->id} has no refund {$id}."))
            ->values()
            ->all();
    }

    private function order(TaxInvoice $invoice): Order
    {
        $document = OrderRow::query()->withoutGlobalScope('tenant')->where(['tenant_id' => $invoice->tenant_id, 'id' => $invoice->order_id])->value('document')
            ?? throw new LogicException("Tax invoice {$invoice->id} has no order.");

        return OrderDocument::fromArray(is_string($document) ? json_decode($document, true, flags: JSON_THROW_ON_ERROR) : $document);
    }
}
