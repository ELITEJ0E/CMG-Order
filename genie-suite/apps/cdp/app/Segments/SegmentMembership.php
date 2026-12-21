<?php

namespace App\Segments;

use App\Models\InCdpDatabase;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A Member's period in a Segment (slice 8c, D8): from the as-of date of the run they first matched in, to the as-of
 * date of the first run they no longer did. Open while `exited_on` is null; a Member who comes back gets a new period.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $segment_id
 * @property string $member_id
 * @property Carbon $entered_on
 * @property int $entered_version_id
 * @property Carbon|null $exited_on
 * @property Carbon $updated_at
 * @property-read Segment $segment
 */
class SegmentMembership extends Model
{
    use BelongsToTenant;
    use InCdpDatabase;

    public const CREATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['entered_on' => 'date', 'exited_on' => 'date'];
    }

    /**
     * @param  Builder<SegmentMembership>  $query
     */
    public function scopeOpen(Builder $query): void
    {
        $query->whereNull('exited_on');
    }

    /**
     * @return BelongsTo<Segment, $this>
     */
    public function segment(): BelongsTo
    {
        return $this->belongsTo(Segment::class);
    }
}
