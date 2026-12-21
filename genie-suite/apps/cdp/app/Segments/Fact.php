<?php

namespace App\Segments;

/**
 * The catalogue of facts a Segment's rules can test (slice 8, *Pieces*). Each key is a contract: Segment Versions
 * name it, so renaming or removing one needs a data migration of stored rules. Every fact is as of the warehouse's
 * as-of date, and every window counts back from it (D6). Voided orders never count.
 */
enum Fact: string
{
    // Visits and spend. Amounts are in sen.
    case LastVisit = 'last_visit';
    case FirstVisit = 'first_visit';
    case Visits = 'visits';
    case Spend = 'spend';
    case AverageSpend = 'average_spend';

    // Rhythm (D3). Visit Cadence is the Usual Gap's band (`Rhythm`), as v1.1's `seg-model.js` names it.
    case VisitCadence = 'visit_cadence';
    case UsualGapDays = 'usual_gap_days';
    case LifecycleStage = 'lifecycle_stage';

    // Where and how. Values are Genie POS IDs (D11).
    case FavouriteOutlet = 'favourite_outlet';
    case MainChannel = 'main_channel';
    case MainOrderType = 'main_order_type';
    // The Day Part of most of their Visits over the 364 days to the as-of date (`DayPart`; v1.1's Usual daypart).
    case MainDayPart = 'main_day_part';
    case VisitedOutlet = 'visited_outlet';
    case TopOutletShare = 'top_outlet_share';

    // Loyalty (D14).
    case Tier = 'tier';
    case TierReached = 'tier_reached';
    case PointsBalance = 'points_balance';
    case PointsEarned = 'points_earned';
    case PointsRedeemed = 'points_redeemed';
    case PointsExpiring = 'points_expiring';

    // Profile and consent.
    case BirthdayMonth = 'birthday_month';
    case Joined = 'joined';
    case JoinedOutlet = 'joined_outlet';
    case Consent = 'consent';
    case ProfileComplete = 'profile_complete';

    /** A window is any number of days up to this (D6); the builder offers presets. */
    public const MAX_DAYS = 730;

    /** Points expiring are counted this far ahead at most. */
    public const MAX_EXPIRING_DAYS = 365;

    public const PRESET_DAYS = [28, 63, 91, 182, 364];

    /** As `lifecycle_stage` holds them in the warehouse (D3). */
    public const STAGES = ['never_visited', 'active', 'lapsing', 'at_risk', 'dormant'];

    /** The channels the warehouse holds consent for, as `consent_<channel>`. Push is set in the mobile app (slice 9c). */
    public const CHANNELS = ['sms', 'email', 'whatsapp', 'push'];

    /**
     * @return list<Operator>
     */
    public function operators(): array
    {
        $numbers = [Operator::AtLeast, Operator::AtMost, Operator::Equals, Operator::Between];

        return match ($this) {
            self::LastVisit, self::FirstVisit => [Operator::Within, Operator::NotWithin, Operator::Never],
            self::TierReached, self::Joined => [Operator::Within, Operator::NotWithin],
            self::Visits, self::Spend, self::AverageSpend, self::TopOutletShare,
            self::PointsBalance, self::PointsEarned, self::PointsRedeemed, self::PointsExpiring => $numbers,
            self::UsualGapDays => [...$numbers, Operator::Unknown],
            // v1.1 `seg-model.js`: is / is not. A Member with no value (no Visit in 364 days for a favourite outlet or
            // a Day Part) matches neither: "none of" means one, but not these. A Member with no tier is on the lowest.
            self::LifecycleStage, self::FavouriteOutlet, self::Tier, self::MainDayPart => [Operator::AnyOf, Operator::NoneOf],
            // Every Member has one cadence, Rhythm Not Yet Known among them, so "is not" needs no value of its own.
            self::VisitCadence => [Operator::AnyOf, Operator::NoneOf],
            self::MainChannel, self::MainOrderType, self::VisitedOutlet, self::JoinedOutlet => [Operator::AnyOf],
            self::BirthdayMonth => [Operator::AnyOf, Operator::CurrentMonth],
            self::Consent => [Operator::Granted, Operator::NotGranted],
            self::ProfileComplete => [Operator::Yes, Operator::No],
        };
    }

    /**
     * Whether a condition with this operator counts over the last N days: never, when it chooses (no days means
     * ever), or always.
     */
    public function window(Operator $operator): Window
    {
        return match (true) {
            in_array($operator, [Operator::Within, Operator::NotWithin], true) => Window::Required,
            in_array($this, [self::AverageSpend, self::VisitedOutlet, self::PointsExpiring], true) => Window::Required,
            in_array($this, [self::Visits, self::Spend, self::PointsEarned, self::PointsRedeemed], true) => Window::Optional,
            default => Window::None,
        };
    }

    public function maxDays(): int
    {
        return $this === self::PointsExpiring ? self::MAX_EXPIRING_DAYS : self::MAX_DAYS;
    }

    /**
     * The largest number a condition on this fact may compare with: a percentage for the top outlet's share.
     */
    public function maxNumber(): int
    {
        return $this === self::TopOutletShare ? 100 : 1_000_000_000;
    }
}
