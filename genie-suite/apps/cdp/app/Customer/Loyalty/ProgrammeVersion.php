<?php

namespace App\Customer\Loyalty;

use App\Customer\BusinessDay;
use App\Customer\CustomerModel;
use App\Models\User;
use App\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * One saved version of a Tenant's loyalty programme (R1). Saving the settings adds a version and never changes
 * one. A version starts when it is saved, or at the start of a later business day staff chose (HITL 39); one that
 * waits to start can be cancelled, by staff or by a later save, and then never starts. The programme in force at a
 * moment is the latest saved version that had started by then and was not cancelled, and an order earns under the
 * version in force when it was completed. A Tenant that has never saved its settings has loyalty off, with the
 * Hungry House programme as the starting point (P1).
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $version 0 for the defaults, never saved
 * @property bool $enabled
 * @property string $points_per_ringgit e.g. "1.00"
 * @property list<array{code: string, name: string, from_points: int, multiplier_bp: int, reward_up?: int|null, reward_birthday?: int|null, reward_monthly?: int|null, perk?: string|null}> $tiers thresholds in qualifying points; rewards and perk since HITL 40
 * @property TierPeriod $tier_period what a tier is counted on (HITL 35)
 * @property TierReview $tier_review how often tiers are reviewed
 * @property TierMoveDown $tier_move_down how a Member moves down at a review
 * @property string $points_name_one what Members read for one point (HITL 36): "point" until staff name it
 * @property string $points_name_many what Members read for many points: "points"
 * @property int|null $expiry_months null when points never expire
 * @property int $redemption_points points per unit
 * @property int $redemption_unit sen per unit
 * @property int $minimum_units
 * @property bool $points_to_cash Members may spend points as a cash discount in the mini program and the app (slice 13b)
 * @property bool $earn_on Members earn points on what they spend (HITL 37); off, orders earn nothing, and the rest stays on
 * @property list<string> $earn_channels the LoyaltyChannel values whose orders earn
 * @property list<string> $spend_channels the LoyaltyChannel values where points may be spent as money off
 * @property int $spend_max_share the most of an order's amount due, in percent, points may pay
 * @property bool $points_to_voucher Members may claim vouchers with points: the mobile app's Rewards (HITL 37)
 * @property int $user_id
 * @property Carbon $created_at when it was saved
 * @property Carbon $starts_at when it is in force from: when it was saved, or 00:00 in Malaysia of a later day
 * @property-read User $user
 * @property-read ProgrammeCancellation|null $cancellation
 */
class ProgrammeVersion extends CustomerModel
{
    use BelongsToTenant;

    public const UPDATED_AT = null;

    /** The settings staff save, in the order the settings page shows them. */
    public const array SETTINGS = [
        'enabled', 'points_per_ringgit', 'earn_on', 'earn_channels', 'tiers', 'tier_period', 'tier_review', 'tier_move_down', 'points_name_one', 'points_name_many', 'expiry_months',
        'redemption_points', 'redemption_unit', 'minimum_units', 'points_to_cash', 'spend_max_share', 'spend_channels', 'points_to_voucher',
    ];

    /** A tier with no rewards and no perk (HITL 40), as each of the defaults is. */
    private const array NO_REWARDS = ['reward_up' => null, 'reward_birthday' => null, 'reward_monthly' => null, 'perk' => null];

    /**
     * The Hungry House programme (`seed_eios_hh_loyalty_tiers.csv`), off until it is turned on (P1). Its tiers are
     * counted as they always were (HITL 35): the 12 months up to the day, each Member reviewed once their 12 months are
     * up (on the next first of the month), straight to the tier their points reach.
     */
    public const array DEFAULTS = [
        'enabled' => false,
        'points_per_ringgit' => '1.00',
        'tiers' => [
            ['code' => 'BRONZE', 'name' => 'Bronze', 'from_points' => 0, 'multiplier_bp' => 10000, ...self::NO_REWARDS],
            ['code' => 'SILVER', 'name' => 'Silver', 'from_points' => 500, 'multiplier_bp' => 12500, ...self::NO_REWARDS],
            ['code' => 'GOLD', 'name' => 'Gold', 'from_points' => 1500, 'multiplier_bp' => 15000, ...self::NO_REWARDS],
            ['code' => 'PLATINUM', 'name' => 'Platinum', 'from_points' => 3500, 'multiplier_bp' => 20000, ...self::NO_REWARDS],
        ],
        'tier_period' => 'rolling_12',
        'tier_review' => 'monthly',
        'tier_move_down' => 'qualified',
        'points_name_one' => 'point',
        'points_name_many' => 'points',
        'expiry_months' => 12,
        'redemption_points' => 100,
        'redemption_unit' => 100,
        'minimum_units' => 1,
        'points_to_cash' => false,
        // Where Members earn and spend (HITL 37): everywhere, with no share of an order kept from points, as before.
        'earn_on' => true,
        'earn_channels' => ['pos', 'mini_program', 'app'],
        'spend_channels' => ['mini_program', 'app'],
        'spend_max_share' => 100,
        'points_to_voucher' => true,
    ];

    /** How far ahead a change may be set to start (HITL 39). */
    public const MAX_DAYS_AHEAD = 366;

    /** A tier is kept this long from reaching it, then reviewed (D2). */
    public const TIER_MONTHS = 12;

    protected $table = 'loyalty_programme_versions';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'enabled' => 'boolean',
            'points_per_ringgit' => 'decimal:2',
            'tiers' => 'array',
            'expiry_months' => 'integer',
            'redemption_points' => 'integer',
            'redemption_unit' => 'integer',
            'minimum_units' => 'integer',
            'points_to_cash' => 'boolean',
            'earn_on' => 'boolean',
            'earn_channels' => 'array',
            'spend_channels' => 'array',
            'spend_max_share' => 'integer',
            'points_to_voucher' => 'boolean',
            'tier_period' => TierPeriod::class,
            'tier_review' => TierReview::class,
            'tier_move_down' => TierMoveDown::class,
            'starts_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // A version saved without a start starts when it is saved.
        static::creating(function (self $version): void {
            $version->created_at ??= $version->freshTimestamp();
            $version->starts_at ??= $version->created_at;
        });
    }

    /**
     * The current Tenant's programme now.
     */
    public static function current(): self
    {
        return self::inForceAt(now());
    }

    /**
     * The version that was in force at the time: the defaults, which are off, before the first one started.
     */
    public static function inForceAt(CarbonInterface $at): self
    {
        return self::query()->notCancelled()->where('starts_at', '<=', $at)->orderByDesc('version')->first() ?? self::defaults();
    }

    /**
     * The version saved to start on a later day, if there is one: a save cancels any other, so there is at most one.
     */
    public static function waiting(): ?self
    {
        return self::query()->notCancelled()->where('starts_at', '>', now())->orderByDesc('version')->first();
    }

    /**
     * The number the next saved version takes: after every version saved, a cancelled or waiting one too.
     */
    public static function nextNumber(): int
    {
        return (int) self::query()->max('version') + 1;
    }

    /**
     * @param  Builder<self>  $query
     */
    protected function scopeNotCancelled(Builder $query): void
    {
        $query->whereDoesntHave('cancellation');
    }

    /**
     * The business day it starts on.
     */
    public function startsOn(): CarbonImmutable
    {
        return BusinessDay::on($this->starts_at);
    }

    public static function defaults(): self
    {
        return (new self)->forceFill([...self::DEFAULTS, 'version' => 0]);
    }

    /**
     * @return list<Tier>
     */
    public function tierList(): array
    {
        return array_map(Tier::fromArray(...), $this->tiers);
    }

    public function tier(?string $code): ?Tier
    {
        foreach ($this->tierList() as $tier) {
            if ($tier->code === $code) {
                return $tier;
            }
        }

        return null;
    }

    /**
     * The highest tier whose threshold the qualifying points reach.
     */
    public function tierFor(int $points): Tier
    {
        $reached = $this->tierList()[0];

        foreach ($this->tierList() as $tier) {
            if ($points >= $tier->fromPoints) {
                $reached = $tier;
            }
        }

        return $reached;
    }

    /**
     * Where the tier is in the programme: 0 for the first.
     */
    public function rank(Tier $tier): int
    {
        return (int) array_search($tier->code, array_column($this->tiers, 'code'), true);
    }

    public function nextTier(Tier $tier): ?Tier
    {
        return $this->tierList()[$this->rank($tier) + 1] ?? null;
    }

    public function tierBelow(Tier $tier): ?Tier
    {
        return $this->tierList()[$this->rank($tier) - 1] ?? null;
    }

    /**
     * The base rate in hundredths of a point per RM1: what an order's qualifying points are counted at.
     */
    public function baseRate(): int
    {
        return (int) round((float) $this->points_per_ringgit * 100);
    }

    /**
     * Points per RM1 in millionths at the tier: the base rate in hundredths times the multiplier in basis points
     * (R3), so points are worked out in integers.
     */
    public function earnRate(Tier $tier): int
    {
        return $this->baseRate() * $tier->multiplierBp;
    }

    /**
     * Whether an order in the channel earns points (HITL 37): earning is on, and in that channel.
     */
    public function earnsIn(LoyaltyChannel $channel): bool
    {
        return $this->earn_on && in_array($channel->value, $this->earn_channels, true);
    }

    /**
     * Whether points may be spent as money off on an order in the channel (HITL 37).
     */
    public function spendsIn(LoyaltyChannel $channel): bool
    {
        return $this->points_to_cash && in_array($channel->value, $this->spend_channels, true);
    }

    /**
     * Whether a Member can spend points as money off on an order in the channel now: the programme is on, and lets
     * them be spent there. PointsToCash refuses a hold otherwise.
     */
    public function offersPointsToCashIn(LoyaltyChannel $channel): bool
    {
        return $this->enabled && $this->spendsIn($channel);
    }

    /**
     * The most points may take off the amount due, in sen: the programme's share of it, rounded down (HITL 37).
     */
    public function maxDiscount(int $amountDue): int
    {
        return intdiv($amountDue * $this->spend_max_share, 100);
    }

    /**
     * The cash discount the points buy, in sen, when they are a whole number of units.
     */
    public function discountFor(int $points): int
    {
        return intdiv($points, $this->redemption_points) * $this->redemption_unit;
    }

    /**
     * The day points earned on this day are gone, or null when they never expire (D3, R6).
     */
    public function expiresOn(CarbonInterface $earnedOn): ?CarbonImmutable
    {
        return $this->expiry_months === null ? null : CarbonImmutable::parse($earnedOn->toDateString())->addMonthsNoOverflow($this->expiry_months);
    }

    /**
     * @return array<string, mixed>
     */
    public function settings(): array
    {
        return [
            ...$this->only(self::SETTINGS),
            // Every tier with all its keys, so a version saved before tier rewards (HITL 40) compares equal to the same
            // programme saved since.
            'tiers' => array_map(fn (Tier $tier): array => $tier->toArray(), $this->tierList()),
            'points_per_ringgit' => (string) $this->points_per_ringgit,
            'tier_period' => $this->tier_period->value,
            'tier_review' => $this->tier_review->value,
            'tier_move_down' => $this->tier_move_down->value,
        ];
    }

    /**
     * @return HasOne<ProgrammeCancellation, $this>
     */
    public function cancellation(): HasOne
    {
        // Both are the current Tenant's (BelongsToTenant), so the version's number finds it.
        return $this->hasOne(ProgrammeCancellation::class, 'version', 'version');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
