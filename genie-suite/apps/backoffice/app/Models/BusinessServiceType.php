<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A service type a business supports (business-level). Stores may only enable
 * types that exist here for their business.
 */
#[Fillable(['business_id', 'service_type'])]
class BusinessServiceType extends Model
{
    use SoftDeletes;

    protected $table = 'business_service_types';

    /**
     * @return BelongsTo<Business, $this>
     */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }
}
