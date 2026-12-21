<?php

namespace App\Models;

use App\Data\Brief\BriefItemStatus;
use App\Services\AiEngine\BriefAttachment;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One line of a Daily Business Brief: a short text for the card, its status,
 * and the context behind it (the engine's factual background, not card copy).
 *
 * @property BriefItemStatus $status
 */
class DailyBriefItem extends Model
{
    protected $fillable = [
        'daily_brief_id',
        'position',
        'text',
        'status',
        'context',
    ];

    protected $casts = [
        'position' => 'integer',
        'status' => BriefItemStatus::class,
    ];

    public function dailyBrief(): BelongsTo
    {
        return $this->belongsTo(DailyBrief::class);
    }

    /**
     * This item, attached to an Ask Beely question.
     */
    public function toAttachment(): BriefAttachment
    {
        $brief = $this->dailyBrief;

        return BriefAttachment::item(
            $brief->closing_date->format('Y-m-d'),
            $this->text,
            $this->status,
            $brief->writtenAt()->toIso8601String(),
        );
    }
}
