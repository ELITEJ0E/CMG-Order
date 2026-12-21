<?php

namespace App\Automations;

use App\Customer\Moments\MomentKind;

/**
 * What an Automation acts on (CDP prototype v1.1, K8a): the prototype's eight triggers, one Automation each per
 * Tenant. Each but near tier is a Member Moment; near tier is a condition read when it runs. Each has the timings
 * the prototype offers it, and a fixed rule of how often it reaches a Member: once per Moment, once per occasion (a
 * birthday's year, a tier), and for two, at most once in a number of days.
 */
enum AutomationTrigger: string
{
    /** Joined: right away, or days after joining. Once per Member. */
    case Welcome = 'welcome';

    /** Completed their profile in the app: right away. Once per Member. */
    case ProfileCompleted = 'profile_completed';

    /** Their first order: days after it. Once per Member. */
    case FirstOrder = 'first_order';

    /** Their birthday: the 1st of the birthday month, days before, or on the day. Once per Member a year. */
    case Birthday = 'birthday';

    /** Some of their points are about to expire: days before. Once per day their points expire. */
    case PointsExpiring = 'points_expiring';

    /** Within a share of the points their next tier needs. Once per tier, at most once every 30 days. */
    case NearTier = 'near_tier';

    /** Reached a higher tier: right away, or days after. Once per tier reached. */
    case TierUp = 'tier_up';

    /** Became Lapsing: right away, or days after. Once per lapse, at most once every 90 days. */
    case Lapsed = 'lapsed';

    /** The custom timing's range in days, and in % for near tier (the prototype's `cRange`). */
    public const array CUSTOM_DAYS = [1, 60];

    public const array CUSTOM_PERCENT = [5, 50];

    /**
     * The Member Moment it acts on, or null for near tier.
     */
    public function moment(): ?MomentKind
    {
        return match ($this) {
            self::Welcome => MomentKind::Joined,
            self::ProfileCompleted => MomentKind::ProfileCompleted,
            self::FirstOrder => MomentKind::FirstVisit,
            self::Birthday => MomentKind::Birthday,
            self::PointsExpiring => MomentKind::PointsExpiring,
            self::NearTier => null,
            self::TierUp => MomentKind::TierUp,
            self::Lapsed => MomentKind::Lapsed,
        };
    }

    /**
     * Whether its Moment is a day rather than something that happened at a time (a birthday, the day points expire,
     * the day a Member became Lapsing): it goes out on its day at the Send At time, or when quiet hours end.
     */
    public function isDated(): bool
    {
        return in_array($this, [self::Birthday, self::PointsExpiring, self::Lapsed], true);
    }

    /**
     * The timings it takes (the prototype's PRESETS and CUSTOM).
     *
     * @return list<AutomationTiming>
     */
    public function timings(): array
    {
        return match ($this) {
            self::Welcome, self::TierUp, self::Lapsed => [AutomationTiming::RightAway, AutomationTiming::DaysAfter],
            self::ProfileCompleted => [AutomationTiming::RightAway],
            self::FirstOrder => [AutomationTiming::DaysAfter],
            self::Birthday => [AutomationTiming::MonthStart, AutomationTiming::DaysBefore, AutomationTiming::OnTheDay],
            self::PointsExpiring => [AutomationTiming::DaysBefore],
            self::NearTier => [AutomationTiming::Within],
        };
    }

    /**
     * Whether the timing, with its days or %, is one it takes: days from 1 to 60, a share from 5 to 50 %.
     */
    public function allows(AutomationTiming $timing, ?int $value): bool
    {
        if (! in_array($timing, $this->timings(), true)) {
            return false;
        }

        [$min, $max] = match ($timing) {
            AutomationTiming::DaysAfter, AutomationTiming::DaysBefore => self::CUSTOM_DAYS,
            AutomationTiming::Within => self::CUSTOM_PERCENT,
            default => [null, null],
        };

        return $min === null ? $value === null : $value !== null && $value >= $min && $value <= $max;
    }

    /**
     * The Prebuilt Segment whose Members it reaches, by its key, so that Segment lists it in Used In (CDP prototype
     * v1.1 `seg-model.js` `AUTO_SEG_CODE`, `campaigns-data.js` `AUTO_SEG`, deck p.08): Lapsing for a lapse, Birthday
     * This Month for a birthday, New members with one order for a first order (`AUTO_SEG`; `AUTO_SEG_CODE` names New
     * Joiners), Incomplete Profile for a completed profile (the profile offer's Members). The others reach Members no
     * Segment names; null.
     */
    public function prebuiltSegment(): ?string
    {
        return match ($this) {
            self::Lapsed => 'lapsing',
            self::Birthday => 'birthday_this_month',
            self::FirstOrder => 'new_members_one_order',
            self::ProfileCompleted => 'incomplete_profile',
            default => null,
        };
    }

    /**
     * At most once in this many days for a Member, on top of its once rule, or null.
     */
    public function capDays(): ?int
    {
        return match ($this) {
            self::Lapsed => 90,
            self::NearTier => 30,
            default => null,
        };
    }

    /**
     * When it goes out, as a sentence (the prototype's timing labels, as `automationTimingText` in campaigns.ts has
     * them): "3 days after their first order", "On the birthday".
     */
    public function timingText(AutomationTiming $timing, ?int $value): string
    {
        $days = $value ?? 0;

        return match ($timing) {
            AutomationTiming::RightAway => $this === self::Lapsed ? __('When they become Lapsing') : __('Right away'),
            AutomationTiming::OnTheDay => __('On the birthday'),
            AutomationTiming::MonthStart => __('1st of the birthday month'),
            AutomationTiming::Within => __('When within :percent% of the next tier', ['percent' => $days]),
            AutomationTiming::DaysBefore => match ($this) {
                self::Birthday => ($days === 1 ? __('1 day before the birthday') : __(':count days before the birthday', ['count' => $days])),
                default => ($days === 1 ? __('1 day before they expire') : __(':count days before they expire', ['count' => $days])),
            },
            AutomationTiming::DaysAfter => match ($this) {
                self::Welcome => ($days === 1 ? __('1 day after joining') : __(':count days after joining', ['count' => $days])),
                self::FirstOrder => ($days === 1 ? __('1 day after their first order') : __(':count days after their first order', ['count' => $days])),
                self::Lapsed => ($days === 1 ? __('1 day after they become Lapsing') : __(':count days after they become Lapsing', ['count' => $days])),
                default => ($days === 1 ? __('1 day after') : __(':count days after', ['count' => $days])),
            },
        };
    }
}
