<?php

namespace App\Models;

use App\Einvoice\OutboxAction;
use App\Outbox\OutboxStatus;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A step of a tax invoice's way to LHDN (B14a): submit its document, or poll its submission. Queued in the same
 * transaction as the invoice (App\Einvoice\TaxInvoices) and done by App\Einvoice\DeliverEinvoices. Kept 30 days once
 * done.
 *
 * @property int $id
 * @property int $tenant_id
 * @property string $tax_invoice_id
 * @property OutboxAction $action
 * @property OutboxStatus $status
 * @property int $attempts
 * @property Carbon $next_attempt_at
 * @property Carbon $give_up_at submit: 72 hours after it was queued; poll: 24 hours
 * @property string|null $last_error a code and a status, never a document or a buyer
 * @property Carbon|null $delivered_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
final class EinvoiceOutboxRow extends Model
{
    use BelongsToTenant, MassPrunable;

    public const KEEP_DAYS = 30;

    protected $table = 'einvoice_outbox';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'tenant_id' => 'integer',
            'action' => OutboxAction::class,
            'status' => OutboxStatus::class,
            'attempts' => 'integer',
            'next_attempt_at' => 'datetime',
            'give_up_at' => 'datetime',
            'delivered_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<TaxInvoice, $this> */
    public function taxInvoice(): BelongsTo
    {
        return $this->belongsTo(TaxInvoice::class);
    }

    /** @return Builder<self> */
    public function prunable(): Builder
    {
        return self::query()->withoutGlobalScope('tenant')
            ->whereIn('status', [OutboxStatus::Delivered, OutboxStatus::Rejected])
            ->where('updated_at', '<', now()->subDays(self::KEEP_DAYS));
    }
}
