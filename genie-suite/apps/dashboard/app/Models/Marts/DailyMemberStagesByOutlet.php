<?php

namespace App\Models\Marts;

use App\Models\WarehouseModel;

/**
 * Members in each band (active, cooling, at_risk, lapsed, lost, never_visited)
 * as of each day, by the outlet of the visit that started the band and the
 * channel the member joined through, with their usual monthly spend (step 18,
 * HITL 29). Never-visited members have an empty outlet and channel.
 */
class DailyMemberStagesByOutlet extends WarehouseModel
{
    protected $table = 'marts.mart_daily_member_stages_by_outlet';

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'business_date' => 'date',
            'members' => 'integer',
            'usual_monthly_spend' => 'decimal:2',
        ];
    }
}
