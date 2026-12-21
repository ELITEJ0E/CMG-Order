<?php

declare(strict_types=1);

namespace App\Models;

use Genie\Shared\Enums\PaymentChannel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A payment channel a business allows at checkout (API side; this app owns the `business_payment_channels` migration).
 */
#[Fillable(['business_id', 'channel', 'enabled', 'updated_by'])]
class BusinessPaymentChannel extends Model
{
    protected $table = 'business_payment_channels';

    protected function casts(): array
    {
        return ['enabled' => 'boolean'];
    }

    /**
     * @return BelongsTo<Business, $this>
     */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function paymentChannel(): ?PaymentChannel
    {
        return PaymentChannel::tryFrom((string) $this->channel);
    }
}
