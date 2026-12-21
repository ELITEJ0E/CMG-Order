<?php

namespace App\Broadcasting\Whatsapp;

use App\Messaging\Whatsapp\TemplateLanguage;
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
 * Staff's WhatsApp message, written once and reviewed by Meta before a Campaign can send it (K2b). What it says is in
 * its versions: the latest is the one staff see and change, and the latest approved one is the one Campaigns send, so
 * a change in review never stops a Campaign. Its name and language are Meta's key for it, fixed once it is submitted.
 * Archived, never deleted: Broadcasts name it.
 *
 * @property int $id
 * @property int $tenant_id
 * @property string $name
 * @property string $meta_name
 * @property TemplateLanguage $language
 * @property int|null $created_by
 * @property Carbon|null $archived_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read WhatsappTemplateVersion $latest
 * @property-read WhatsappTemplateVersion|null $sendable
 */
class WhatsappTemplate extends Model
{
    use BelongsToTenant;
    use InCdpDatabase;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['language' => TemplateLanguage::class, 'archived_at' => 'datetime'];
    }

    /**
     * Its status: its latest version's.
     */
    public function status(): TemplateStatus
    {
        return $this->latest->status;
    }

    /**
     * Whether Meta has seen it: its name and language are then fixed.
     */
    public function wasSubmitted(): bool
    {
        return $this->versions()->where('status', '<>', TemplateStatus::Draft->value)->exists();
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    /**
     * @param  Builder<WhatsappTemplate>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->whereNull('archived_at');
    }

    /**
     * Whether another of the Tenant's templates that is not archived has this name, as Meta reads names.
     */
    public static function nameTaken(string $name, ?int $except = null): bool
    {
        return self::query()->active()
            ->where('meta_name', TemplateChecks::metaName($name))
            ->when($except !== null, fn ($query) => $query->whereKeyNot($except))
            ->exists();
    }

    /**
     * @return HasMany<WhatsappTemplateVersion, $this>
     */
    public function versions(): HasMany
    {
        return $this->hasMany(WhatsappTemplateVersion::class);
    }

    /**
     * @return HasOne<WhatsappTemplateVersion, $this>
     */
    public function latest(): HasOne
    {
        return $this->hasOne(WhatsappTemplateVersion::class)->ofMany('number', 'max');
    }

    /**
     * The version Campaigns send: the latest Meta approved.
     *
     * @return HasOne<WhatsappTemplateVersion, $this>
     */
    public function sendable(): HasOne
    {
        return $this->hasOne(WhatsappTemplateVersion::class)->ofMany(['number' => 'max'], function (Builder $query): void {
            $query->where('status', TemplateStatus::Approved->value);
        });
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
