<?php

namespace App\Customer\Vouchers;

use App\Customer\CustomerModel;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One promo code (ADR-050), in capitals, unique in the Tenant forever. A unique code points at the copy it was collected
 * into; a shared code's row never does, as many Members collect it.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $batch_id
 * @property int $voucher_id
 * @property string $code
 * @property string|null $member_voucher_id
 * @property Carbon|null $collected_at
 */
class VoucherCode extends CustomerModel
{
    use BelongsToTenant;

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['collected_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<VoucherCodeBatch, $this>
     */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(VoucherCodeBatch::class, 'batch_id');
    }

    /**
     * @return BelongsTo<Voucher, $this>
     */
    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class);
    }
}
