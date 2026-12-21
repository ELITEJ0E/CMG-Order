<?php

namespace App\Segments;

use App\Models\InCdpDatabase;
use App\Models\User;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * A saved, versioned rule set over Member facts that selects Members (slice 8). Its rules are its latest
 * SegmentVersion. A Prebuilt Segment is Genie's (D7): only `segments:sync-prebuilt` changes it, and staff duplicate
 * it to adapt it. A Segment is archived, never deleted, because a Campaign may name one of its versions (D5).
 *
 * @property int $id
 * @property int $tenant_id
 * @property string $name for a Prebuilt Segment, Genie's English name; show PrebuiltSegments::name()
 * @property string|null $description
 * @property string|null $prebuilt_key
 * @property Carbon|null $archived_at
 * @property int|null $created_by
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read SegmentVersion $latestVersion
 */
class Segment extends Model
{
    use BelongsToTenant;
    use InCdpDatabase;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['archived_at' => 'datetime'];
    }

    public function isPrebuilt(): bool
    {
        return $this->prebuilt_key !== null;
    }

    /**
     * Its family: Genie's for a Prebuilt Segment, none for the Tenant's own (HITL 21).
     */
    public function family(): ?SegmentFamily
    {
        return $this->isPrebuilt() ? PrebuiltSegments::family($this->prebuilt_key) : null;
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    /**
     * The name staff see: a Prebuilt Segment's in their language.
     */
    public function displayName(): string
    {
        return $this->isPrebuilt() ? PrebuiltSegments::name($this->prebuilt_key) ?? $this->name : $this->name;
    }

    public function displayDescription(): ?string
    {
        return $this->isPrebuilt() ? PrebuiltSegments::description($this->prebuilt_key) ?? $this->description : $this->description;
    }

    public function rules(): Rules
    {
        return $this->latestVersion->rules();
    }

    /**
     * @param  Builder<Segment>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->whereNull('archived_at');
    }

    /**
     * @return HasMany<SegmentVersion, $this>
     */
    public function versions(): HasMany
    {
        return $this->hasMany(SegmentVersion::class);
    }

    /**
     * @return HasOne<SegmentVersion, $this>
     */
    public function latestVersion(): HasOne
    {
        return $this->hasOne(SegmentVersion::class)->latestOfMany('version');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
