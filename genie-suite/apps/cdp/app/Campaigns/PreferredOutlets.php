<?php

namespace App\Campaigns;

use App\Segments\Condition;
use App\Segments\Fact;
use App\Segments\Operator;
use App\Segments\Rules;

/**
 * A Campaign's Preferred Outlet (CDP prototype v1.1 `campaign-builder.html` Who step, K5): its Segment's Members whose
 * preferred outlet, the one they order from most, is one of these. All outlets when none are set; the outlet goal's
 * own outlet for that goal. Reach counts and a send picks its Members by the same narrowing.
 */
final class PreferredOutlets
{
    /**
     * The outlets that apply, or null for every outlet.
     *
     * @param  list<string>|null  $chosen  staff's, null for All Outlets
     * @return list<string>|null
     */
    public static function of(CampaignGoal $goal, ?string $goalOutlet, ?array $chosen): ?array
    {
        if ($goal === CampaignGoal::OneOutlet) {
            return $goalOutlet === null ? null : [$goalOutlet];
        }

        return $chosen;
    }

    /**
     * The Segment's rules and the Preferred Outlet: unchanged for every outlet, no one for none.
     *
     * @param  list<string>|null  $outlets
     */
    public static function narrow(Rules $rules, ?array $outlets): Rules
    {
        if ($outlets === null) {
            return $rules;
        }

        $values = array_values(array_unique($outlets));
        sort($values);

        return $rules->and(new Condition(Fact::FavouriteOutlet, Operator::AnyOf, $values, null));
    }
}
