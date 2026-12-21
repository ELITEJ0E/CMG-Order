<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Per-business mini program customization. The mini program reads
 * `published_settings` (via the API) — never the draft.
 */
#[Fillable(['business_id', 'draft_settings', 'published_settings', 'published_at', 'updated_by'])]
class MiniConfig extends Model
{
    use SoftDeletes;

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
}
