<?php

namespace App\Models;

use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A business day's Z-report as issued (B7, App\Domain\Report\ZReport): its document is never changed. Written only
 * by App\Reports\ZReports.
 *
 * @property string $id
 * @property int $tenant_id
 * @property string $outlet_id
 * @property string $business_day_id
 * @property Carbon $business_date
 * @property int $sequence 1 for the close's, then 2, 3, … for the supplementary ones
 * @property string $number "Z-20261130-01"
 * @property string|null $supplementary_of the day's first Z-report
 * @property int $through_change the last change of the outlet's feed it counts
 * @property string|null $closed_by
 * @property Carbon $issued_at
 * @property array<string, mixed> $document
 * @property Carbon $created_at
 */
final class ZReport extends Model
{
    use BelongsToTenant;

    public const UPDATED_AT = null;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'tenant_id' => 'integer',
            'business_date' => 'date',
            'sequence' => 'integer',
            'through_change' => 'integer',
            'issued_at' => 'datetime',
            'document' => 'array',
            'created_at' => 'datetime',
        ];
    }
}
