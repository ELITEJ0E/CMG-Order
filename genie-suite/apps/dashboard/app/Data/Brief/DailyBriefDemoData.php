<?php

namespace App\Data\Brief;

use App\Models\DailyBrief;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Today's Brief's demo controls (ai_engine.daily_brief.demo): whether a brief
 * is being written now, why the last one failed, if it did, the closing date
 * Generate offers first (ai_engine.daily_brief.demo_closing_date), and the
 * briefs written before the latest, to page back through.
 */
#[TypeScript(location: ['Brief'])]
class DailyBriefDemoData extends Data
{
    /** The briefs the demo pages through: the latest (Live) and those before it. */
    public const BRIEFS = 5;

    public function __construct(
        public readonly bool $writing,
        public readonly ?string $error,
        public readonly string $closingDate,
        /** @var list<DailyBriefData> Newest first; the latest itself is `brief`. */
        public readonly array $earlier,
    ) {}

    /**
     * @return list<DailyBriefData>
     */
    public static function earlierFor(int $tenantId): array
    {
        return DailyBrief::recentFor($tenantId, self::BRIEFS)
            ->skip(1)
            ->map(fn (DailyBrief $brief): DailyBriefData => DailyBriefData::fromModel($brief))
            ->values()
            ->all();
    }
}
