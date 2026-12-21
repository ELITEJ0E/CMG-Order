<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Per-business mini program customization with draft/publish.
 *
 * The owner edits `draft_settings`; the live mini program reads
 * `published_settings`. `publish()` copies draft -> published.
 */
#[Fillable(['business_id', 'draft_settings', 'published_settings', 'published_at', 'updated_by'])]
class MiniConfig extends Model
{
    use SoftDeletes;

    protected $table = 'mini_configs';

    /**
     * Only these keys may be customized — NOT layout/design. Color tokens come
     * from the shared MiniThemeTokens; the rest are branding assets.
     */
    public const ASSET_KEYS = ['logo', 'hero_image', 'images', 'service_type_icons', 'nav_tabs'];

    public const ALLOWED_KEYS = [
        'background_page', 'surface_soft', 'action_primary',
        'text_primary', 'text_secondary', 'surface_white', 'accent',
        'logo', 'hero_image', 'images',
        // Optional icon per service type: [service_type => stored path]. A type
        // without an entry shows no icon in the mini program.
        'service_type_icons',
        // Bottom nav bar: per-tab custom label/icon (see Genie\Shared\Mini\MiniNavTabs).
        'nav_tabs',
        // Home page: show the service type section (bool, default true).
        'show_service_types',
    ];

    protected function casts(): array
    {
        return [
            'draft_settings' => 'array',
            'published_settings' => 'array',
            'published_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Business, $this>
     */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /**
     * Public URL path for a stored branding asset, e.g.
     * "/uploads/mini/service-type-icons/abc.png". Values saved before the
     * uploads disk existed are bare disk paths ("mini/…"); they map to the
     * same place under /uploads.
     */
    public static function assetUrl(?string $value): ?string
    {
        if (! is_string($value) || $value === '') {
            return null;
        }
        if (str_starts_with($value, '/') || preg_match('#^https?://#i', $value)) {
            return $value;
        }

        return '/uploads/'.ltrim($value, '/');
    }

    public function hasUnpublishedChanges(): bool
    {
        return ($this->draft_settings ?? []) != ($this->published_settings ?? []);
    }

    public function publish(): void
    {
        $this->published_settings = $this->draft_settings;
        $this->published_at = Carbon::now();
        $this->save();
    }
}
