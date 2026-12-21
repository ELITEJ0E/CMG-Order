<?php

namespace App\Segments;

use App\Models\InCdpDatabase;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One daily run of a Segment (slice 8c, D8): the version that ran, the warehouse's as-of date, and how many Members
 * matched, entered and left. Since slice 12c it records Compare's figures too (D13): what those Members did in the 91
 * days to the as-of date, null on earlier runs. One per Segment and as-of date; the database refuses an update or a
 * delete.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $segment_id
 * @property int $segment_version_id
 * @property Carbon $as_of_date
 * @property int $members
 * @property int $entered
 * @property int $exited
 * @property int|null $visits
 * @property int|null $collected
 * @property int|null $visiting_members
 * @property array<string, int>|null $day_part_visits
 * @property array<string, int>|null $channel_visits
 * @property Carbon $ran_at
 * @property-read Segment $segment
 * @property-read SegmentVersion $segmentVersion
 */
class SegmentRun extends Model
{
    use BelongsToTenant;
    use InCdpDatabase;

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'as_of_date' => 'date',
            'members' => 'integer',
            'entered' => 'integer',
            'exited' => 'integer',
            'visits' => 'integer',
            'collected' => 'integer',
            'visiting_members' => 'integer',
            'day_part_visits' => 'array',
            'channel_visits' => 'array',
            'ran_at' => 'datetime',
        ];
    }

    /**
     * How many Members each Segment matched on its latest run, as All Segments shows it, by Segment ID; a Segment not
     * run yet is left out. A Campaign's Segment link and the builders' Segment choices name it (W12).
     *
     * @param  list<int>  $segmentIds
     * @return array<int, int>
     */
    public static function latestMembers(array $segmentIds): array
    {
        if ($segmentIds === []) {
            return [];
        }

        return self::query()
            ->selectRaw('distinct on (segment_id) segment_id, members')
            ->whereIn('segment_id', $segmentIds)
            ->orderBy('segment_id')
            ->orderByDesc('as_of_date')
            ->get()
            ->mapWithKeys(fn (SegmentRun $run): array => [$run->segment_id => $run->members])
            ->all();
    }

    /**
     * @return BelongsTo<Segment, $this>
     */
    public function segment(): BelongsTo
    {
        return $this->belongsTo(Segment::class);
    }

    /**
     * @return BelongsTo<SegmentVersion, $this>
     */
    public function segmentVersion(): BelongsTo
    {
        return $this->belongsTo(SegmentVersion::class);
    }
}
