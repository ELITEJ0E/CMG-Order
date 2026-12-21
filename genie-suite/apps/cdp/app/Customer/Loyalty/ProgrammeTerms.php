<?php

namespace App\Customer\Loyalty;

/**
 * The current Tenant's loyalty terms, for the customer analytics (slice 12, D16): whether the programme and
 * points-to-cash are on, what points are worth when spent, the base rate, and the tiers with their multipliers and
 * thresholds (a tier's page, HITL 3 group C, C1); and the change saved to start on a later day, for the top bar's
 * notifications. One of the Customer API's read classes, with ProgrammeTiers and MemberDirectory.
 */
final class ProgrammeTerms
{
    /**
     * @return array{enabled: bool, pointsToCash: bool, redemptionPoints: int, redemptionUnit: int, minimumPoints: int, pointsPerRinggit: string, tierPeriod: string, tiers: list<array{code: string, name: string, multiplierBp: int, fromPoints: int}>}
     */
    public function current(): array
    {
        $programme = ProgrammeVersion::current();

        return [
            'enabled' => $programme->enabled,
            'pointsToCash' => $programme->points_to_cash,
            'redemptionPoints' => $programme->redemption_points,
            'redemptionUnit' => $programme->redemption_unit,
            'minimumPoints' => $programme->minimum_units * $programme->redemption_points,
            // Points for each RM 1 spent before a tier's multiplier: "1.00".
            'pointsPerRinggit' => (string) $programme->points_per_ringgit,
            // What a tier's qualifying points are counted on (HITL 35): rolling_12 or calendar_year.
            'tierPeriod' => $programme->tier_period->value,
            'tiers' => array_map(
                fn (Tier $tier): array => ['code' => $tier->code, 'name' => $tier->name, 'multiplierBp' => $tier->multiplierBp, 'fromPoints' => $tier->fromPoints],
                $programme->tierList(),
            ),
        ];
    }

    /**
     * The version saved to start on a later day, if there is one, and the business day it starts on: its rules and
     * tier benefits take effect together.
     *
     * @return array{version: int, startsOn: string}|null
     */
    public function waiting(): ?array
    {
        $version = ProgrammeVersion::waiting();

        return $version === null ? null : ['version' => $version->version, 'startsOn' => $version->startsOn()->toDateString()];
    }
}
