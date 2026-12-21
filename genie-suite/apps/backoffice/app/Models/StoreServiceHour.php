<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['store_id', 'service_type', 'day_of_week', 'start_time', 'end_time', 'closed'])]
class StoreServiceHour extends Model
{
    use SoftDeletes;

    protected $table = 'store_service_hours';

    protected function casts(): array
    {
        return ['closed' => 'boolean'];
    }

    /**
     * @return BelongsTo<Store, $this>
     */
    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }
}
