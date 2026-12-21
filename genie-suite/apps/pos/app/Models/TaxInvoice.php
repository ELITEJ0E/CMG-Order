<?php

namespace App\Models;

use App\Domain\Einvoice\Buyer;
use App\Einvoice\InvoiceKind;
use App\Einvoice\InvoiceStatus;
use App\Receipts\PublicPage;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A full tax invoice for an order, or a refund note against one (B14a); a general-public or consolidated invoice, a
 * consolidated refund note, a credit note (B14c): App\Einvoice\TaxInvoices writes it from the order's commands, the
 * month's build and the Back Office; App\Einvoice\DeliverEinvoices takes it to LHDN. The buyer is personal data (PDPA):
 * kept here only, encrypted and hidden, with the document submitted (which holds it too); cleared when the request is
 * withdrawn; none for General Public. Kept 7 years after the end of the year it was issued in (Malaysian tax records
 * [LHDN: check]), a withdrawn or declined request 30 days.
 *
 * @property string $id
 * @property int $tenant_id
 * @property string $supplier_id
 * @property string $outlet_id
 * @property string|null $order_id
 * @property string|null $refund_id a refund note's refund
 * @property InvoiceKind $kind
 * @property string|null $references_id a note's invoice
 * @property string|null $number null until issued
 * @property InvoiceStatus $status
 * @property array<string, mixed>|null $buyer
 * @property string|null $document the bytes submitted
 * @property string|null $document_hash
 * @property int $total sen, tax included
 * @property string|null $requested_by
 * @property string|null $approved_by
 * @property string|null $command_id
 * @property Carbon|null $issued_at
 * @property string|null $submission_uid
 * @property string|null $lhdn_uuid
 * @property string|null $long_id
 * @property string|null $validation_url
 * @property Carbon|null $validated_at
 * @property Carbon|null $cancelled_at
 * @property array{code: string, errors: list<array{code: string|null, target: string|null}>}|null $problem
 * @property string|null $view_token
 * @property string|null $period_start a consolidated document's month, its first day
 * @property string|null $period_end its last day
 * @property string|null $reason a cancellation's or a credit note's, as the Back Office gave it
 * @property Carbon|null $rejection_requested_at LHDN's word that the buyer asked for it to be rejected
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
final class TaxInvoice extends Model
{
    use BelongsToTenant, MassPrunable;

    /** Years kept after the end of the year of issue. */
    public const KEEP_YEARS = 7;

    /** Days a withdrawn or declined request is kept. */
    public const KEEP_WITHDRAWN_DAYS = 30;

    protected $keyType = 'string';

    public $incrementing = false;

    protected $guarded = ['*'];

    protected $hidden = ['buyer', 'document'];

    protected function casts(): array
    {
        return [
            'tenant_id' => 'integer',
            'kind' => InvoiceKind::class,
            'status' => InvoiceStatus::class,
            'buyer' => 'encrypted:array',
            'document' => 'encrypted',
            'total' => 'integer',
            'issued_at' => 'datetime',
            'validated_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'rejection_requested_at' => 'datetime',
            'problem' => 'array',
        ];
    }

    public function buyer(): ?Buyer
    {
        return $this->buyer === null ? null : Buyer::fromArray($this->buyer);
    }

    /** The buyer's copy, GET /i/{token}; null until issued. */
    public function viewUrl(): ?string
    {
        return $this->view_token === null ? null : PublicPage::url('i/'.$this->view_token);
    }

    /** @return BelongsTo<Supplier, $this> */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsTo<self, $this> a note's invoice */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(self::class, 'references_id');
    }

    /** @return HasMany<EinvoiceOutboxRow, $this> */
    public function outboxRows(): HasMany
    {
        return $this->hasMany(EinvoiceOutboxRow::class)->orderBy('id');
    }

    /** @return HasMany<self, $this> the notes against an invoice */
    public function notes(): HasMany
    {
        return $this->hasMany(self::class, 'references_id');
    }

    /** @return HasMany<ConsolidatedOrder, $this> the orders a consolidated invoice covers */
    public function consolidatedOrders(): HasMany
    {
        return $this->hasMany(ConsolidatedOrder::class);
    }

    /** @return HasMany<ConsolidatedRefund, $this> the refunds a consolidated refund note covers */
    public function consolidatedRefunds(): HasMany
    {
        return $this->hasMany(ConsolidatedRefund::class);
    }

    /**
     * The order's own invoices that still stand for its sale (B14c, the one rule): a full or general-public invoice
     * issued, submitted, valid or invalid (an invalid one is being corrected: still the order's), with no credit note
     * against it issued, submitted, valid or invalid. An order with one is never consolidated and never gets a
     * general-public invoice; its refunds raise refund notes against it.
     *
     * @param  Builder<self>  $query
     */
    public function scopeLive(Builder $query): void
    {
        $standing = [InvoiceStatus::Issued->value, InvoiceStatus::Submitted->value, InvoiceStatus::Valid->value, InvoiceStatus::Invalid->value];
        $table = $query->getModel()->getTable();

        $query->whereIn("{$table}.kind", [InvoiceKind::Invoice->value, InvoiceKind::GeneralPublicInvoice->value])
            ->whereIn("{$table}.status", $standing)
            ->whereNotExists(fn ($credit) => $credit->selectRaw('1')->from('tax_invoices as credit')
                ->whereColumn('credit.references_id', "{$table}.id")
                ->where('credit.kind', InvoiceKind::CreditNote->value)
                ->whereIn('credit.status', $standing));
    }

    /**
     * The records the outlet's feed carries (B14c, TaxInvoices::onFeed()): a till's request and the notes against one;
     * never the supplier's general-public and consolidated books.
     *
     * @param  Builder<self>  $query
     */
    public function scopeOnFeed(Builder $query): void
    {
        $table = $query->getModel()->getTable();

        $query->where(fn (Builder $feed) => $feed
            ->where("{$table}.kind", InvoiceKind::Invoice->value)
            ->orWhere(fn (Builder $note) => $note
                ->whereIn("{$table}.kind", [InvoiceKind::RefundNote->value, InvoiceKind::CreditNote->value])
                ->whereExists(fn ($of) => $of->selectRaw('1')->from('tax_invoices as noted')
                    ->whereColumn('noted.id', "{$table}.references_id")
                    ->where('noted.kind', InvoiceKind::Invoice->value))));
    }

    /**
     * Whether the invoice was cancelled at LHDN or a credit note against it stands: it no longer stands for its sale.
     */
    public function isCorrected(): bool
    {
        return $this->status === InvoiceStatus::Cancelled
            || $this->notes()->withoutGlobalScope('tenant')->where('kind', InvoiceKind::CreditNote)
                ->whereIn('status', [InvoiceStatus::Issued, InvoiceStatus::Submitted, InvoiceStatus::Valid, InvoiceStatus::Invalid])->exists();
    }

    /** @return Builder<self> */
    public function prunable(): Builder
    {
        return self::query()->withoutGlobalScope('tenant')
            ->where(fn (Builder $query) => $query
                ->where(fn (Builder $issued) => $issued->whereNotNull('issued_at')->where('issued_at', '<', now('Asia/Kuala_Lumpur')->startOfYear()->subYears(self::KEEP_YEARS)))
                ->orWhere(fn (Builder $withdrawn) => $withdrawn->whereIn('status', [InvoiceStatus::Withdrawn, InvoiceStatus::Declined])->where('updated_at', '<', now()->subDays(self::KEEP_WITHDRAWN_DAYS))));
    }
}
