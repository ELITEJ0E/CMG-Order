<?php

namespace App\Data\Cards;

use App\Data\Members\MemberNotesData;
use App\Data\Rewards\RewardNotesData;
use App\Data\Shared\MetricData;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * A KPI card's figures: its measure, and the area's notes where its page
 * words a line under the change from them (Active Members' share of
 * members, Points Outstanding's points). The words stay in the frontend,
 * as on the pages.
 */
#[TypeScript(location: ['Cards'])]
class KpiCardData extends Data
{
    public function __construct(
        public readonly MetricData $metric,
        public readonly MemberNotesData|RewardNotesData|null $notes = null,
    ) {}
}
