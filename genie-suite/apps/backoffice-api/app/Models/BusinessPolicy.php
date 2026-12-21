<?php

declare(strict_types=1);

namespace App\Models;

use Genie\Shared\Enums\PolicyType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A business's policy page (API side; this app owns the `business_policies` migration).
 * Either HTML `content` written in the portal editor, or a `url` to the
 * business's own website — `mode` says which one is used.
 */
#[Fillable(['business_id', 'type', 'enabled', 'mode', 'content', 'url', 'updated_by'])]
class BusinessPolicy extends Model
{
    use SoftDeletes;

    public const MODE_CONTENT = 'content';
    public const MODE_URL = 'url';

    protected $table = 'business_policies';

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

    public function policyType(): ?PolicyType
    {
        return PolicyType::tryFrom((string) $this->type);
    }

    /**
     * True when the chosen mode actually has something to show.
     */
    public function isConfigured(): bool
    {
        return $this->mode === self::MODE_URL
            ? filled($this->url)
            : filled($this->content);
    }

    /**
     * Shown in the mini program: switched on by the owner AND has content/URL.
     * (`enabled` is null only before the column's default applies → treat as on.)
     */
    public function isVisible(): bool
    {
        return ($this->enabled ?? true) && $this->isConfigured();
    }
}
