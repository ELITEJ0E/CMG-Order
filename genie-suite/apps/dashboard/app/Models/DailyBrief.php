<?php

namespace App\Models;

use App\Services\AiEngine\BriefAttachment;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A Daily Business Brief the AI Engine wrote for a Tenant: a headline and up
 * to five items. The Dashboard shows only the latest (latestFor()); the demo
 * also pages back through the ones before it (recentFor()).
 */
class DailyBrief extends Model
{
    protected $fillable = [
        'daily_brief_api_call_id',
        'tenant_id',
        'closing_date',
        'headline',
    ];

    protected $casts = [
        'closing_date' => 'date:Y-m-d',
    ];

    /**
     * The Tenant's latest brief: the one written last, whatever day it was
     * written from, so a brief just generated for an earlier day shows.
     */
    public static function latestFor(int $tenantId): ?self
    {
        return self::recentFor($tenantId, 1)->first();
    }

    /**
     * The Tenant's last $count briefs, newest first, as latestFor() orders them.
     *
     * @return Collection<int, self>
     */
    public static function recentFor(int $tenantId, int $count): Collection
    {
        return self::query()
            ->where('tenant_id', $tenantId)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->with(['items', 'apiCall'])
            ->limit($count)
            ->get();
    }

    public function apiCall(): BelongsTo
    {
        return $this->belongsTo(DailyBriefApiCall::class, 'daily_brief_api_call_id');
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(DailyBriefItem::class)->orderBy('position');
    }

    /**
     * When the AI Engine wrote it: its call's completion, else when it was saved.
     */
    public function writtenAt(): CarbonInterface
    {
        return $this->apiCall?->completed_at ?? $this->created_at;
    }

    /**
     * The whole brief, attached to an Ask Beely question.
     */
    public function toAttachment(): BriefAttachment
    {
        return BriefAttachment::brief(
            $this->closing_date->format('Y-m-d'),
            $this->headline,
            $this->items
                ->map(fn (DailyBriefItem $item): array => ['text' => $item->text, 'status' => $item->status])
                ->values()
                ->all(),
            $this->writtenAt()->toIso8601String(),
        );
    }
}
