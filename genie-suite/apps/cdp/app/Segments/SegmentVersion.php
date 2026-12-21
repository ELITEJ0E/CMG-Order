<?php

namespace App\Segments;

use App\Models\InCdpDatabase;
use App\Models\User;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One saved set of a Segment's rules (D5). Versions are only ever added: the database refuses an update or a delete.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $segment_id
 * @property int $version
 * @property array{all: list<array<string, mixed>>} $rules
 * @property int|null $user_id null when Genie saved it, for a Prebuilt Segment
 * @property Carbon $created_at
 * @property-read Segment $segment
 * @property-read User|null $user
 */
class SegmentVersion extends Model
{
    use BelongsToTenant;
    use InCdpDatabase;

    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['version' => 'integer', 'rules' => 'array'];
    }

    public function rules(): Rules
    {
        return Rules::parse($this->rules);
    }

    /**
     * @return BelongsTo<Segment, $this>
     */
    public function segment(): BelongsTo
    {
        return $this->belongsTo(Segment::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
