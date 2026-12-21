<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'business_id', 'store_id', 'code', 'name', 'address', 'phone_no', 'longitude', 'latitude',
    'image', 'tier', 'status', 'receive_order',
    'tax_1_applicable', 'tax_2_applicable', 'tax_3_applicable',
    'tax_1', 'tax_2', 'tax_3', 'currency', 'created_by',
])]
class Store extends Model
{
    use SoftDeletes;

    protected function casts(): array
    {
        return [
            'status' => 'boolean',
            'receive_order' => 'boolean',
            'tax_1_applicable' => 'boolean',
            'tax_2_applicable' => 'boolean',
            'tax_3_applicable' => 'boolean',
        ];
    }

    /**
     * The charges on a bill here, as % of the subtotal: tax_1..3, those switched on.
     * The portal's usual Malaysian setup is Tax 1 = SST and Tax 2 = service charge.
     *
     * @return list<array{label: string, rate: float, service: bool}>
     */
    public function charges(): array
    {
        $labels = [1 => 'SST', 2 => 'Service Charge', 3 => 'Tax'];
        $charges = [];
        foreach ($labels as $i => $label) {
            $rate = (float) $this->{"tax_{$i}"};
            if ($this->{"tax_{$i}_applicable"} && $rate > 0) {
                $charges[] = ['label' => $label, 'rate' => round($rate, 4), 'service' => $i === 2];
            }
        }

        return $charges;
    }

    /**
     * @return BelongsTo<Business, $this>
     */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /**
     * @return HasMany<StoreServiceType, $this>
     */
    public function serviceTypes(): HasMany
    {
        return $this->hasMany(StoreServiceType::class);
    }

    /**
     * @return HasMany<StoreServiceHour, $this>
     */
    public function serviceHours(): HasMany
    {
        return $this->hasMany(StoreServiceHour::class);
    }

    /**
     * Payment channels switched on/off for this store (narrows the business list).
     *
     * @return HasMany<StorePaymentChannel, $this>
     */
    public function paymentChannels(): HasMany
    {
        return $this->hasMany(StorePaymentChannel::class);
    }
}
