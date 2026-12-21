<?php

namespace App\Customer\Loyalty;

use App\Customer\BusinessDay;
use Carbon\CarbonImmutable;

/**
 * Where a Member stands in the programme now, as Genie POS shows it at the till and staff see it on the profile:
 * their tier and the next one, their balance, what open reservations hold, and their next points to expire.
 */
final readonly class MemberStanding
{
    /**
     * @param  array{points: int, on: string}|null  $expiring
     * @param  array{one: string, many: string}  $pointsName
     */
    public function __construct(
        public bool $enabled,
        public ?Tier $tier,
        public ?CarbonImmutable $tierReviewOn,
        public ?Tier $nextTier,
        /** The qualifying points the Member still needs to reach the next tier (HITL 35). */
        public int $pointsToNextTier,
        public int $balance,
        public int $held,
        public ?array $expiring,
        /** The tier the Member's qualifying points reach now: what their next order moves them up to (Change Tier, HITL 62). */
        public ?Tier $tierByPoints = null,
        /** What Members call one point and many (HITL 36). */
        public array $pointsName = ['one' => 'point', 'many' => 'points'],
    ) {}

    public static function of(string $memberId): self
    {
        $programme = ProgrammeVersion::current();
        $account = MemberPoints::query()->where('member_id', $memberId)->first();
        $balance = $account->balance ?? 0;
        $held = app(PointsLedger::class)->held($memberId);
        $next = PointLot::query()->where('member_id', $memberId)->where('remaining', '>', 0)->whereNotNull('expires_on')->min('expires_on');
        $expiring = $next === null ? null : [
            'points' => (int) PointLot::query()->where('member_id', $memberId)->where('remaining', '>', 0)->where('expires_on', $next)->sum('remaining'),
            'on' => CarbonImmutable::parse($next)->toDateString(),
        ];

        $pointsName = ['one' => $programme->points_name_one, 'many' => $programme->points_name_many];

        if (! $programme->enabled) {
            return new self(false, null, null, null, 0, $balance, $held, $expiring, pointsName: $pointsName);
        }

        $tiers = app(MemberTiers::class);
        $today = BusinessDay::today();
        $points = $tiers->qualifying($memberId, $programme, $today);
        $tier = $programme->tier($account?->tier) ?? $programme->tierFor($points);
        $nextTier = $programme->nextTier($tier);

        return new self(
            true,
            $tier,
            $account?->tier === $tier->code && $account->tier_review_on !== null ? CarbonImmutable::parse($account->tier_review_on->toDateString()) : null,
            $nextTier,
            $nextTier === null ? 0 : $tiers->toReach($memberId, $programme, $nextTier, $today),
            $balance,
            $held,
            $expiring,
            $programme->tierFor($points),
            $pointsName,
        );
    }

    /**
     * What the Member can spend now: never below 0.
     */
    public function available(): int
    {
        return max(0, $this->balance - $this->held);
    }
}
