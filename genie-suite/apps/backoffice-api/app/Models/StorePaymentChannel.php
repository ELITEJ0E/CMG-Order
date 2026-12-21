<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A payment channel switched on/off for one store (`store_payment_channels`,
 * migrated by the API). Narrows the business list only — see
 * Genie\Shared\Enums\PaymentChannel::enabledForStore().
 */
#[Fillable(['business_id', 'store_id', 'channel', 'enabled', 'updated_by'])]
class StorePaymentChannel extends Model
{
    protected $table = 'store_payment_channels';

    protected function casts(): array
    {
        return ['enabled' => 'boolean'];
    }

    /**
     * @return BelongsTo<Store, $this>
     */
    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }
}
