<?php

namespace App\Customer\Referrals;

/**
 * The Tenant's referral rules (CDP hi-fi v1.0 `referral-rules.html`): whether Members may refer, who may, the first
 * order that counts, what each side gets, the yearly cap and the checks against referring oneself. Each referral keeps
 * the rules as they were when the friend joined (`snapshot`), so a change applies to friends who join after it.
 */
final readonly class ReferralTerms
{
    /** The prototype's: RM 20 within 30 days, 10 a year, by phone and device. */
    public const int DEFAULT_MIN_ORDER = 2000;

    public const int DEFAULT_WITHIN_DAYS = 30;

    public const int DEFAULT_YEARLY_CAP = 10;

    /**
     * @param  string|null  $minTier  the lowest tier that may refer, by code; null: any Member
     * @param  int  $minOrder  sen, after refunds; 0: any amount
     * @param  int|null  $withinDays  null: no limit
     * @param  list<ReferralCheck>  $checks
     */
    public function __construct(
        public bool $enabled,
        public ?string $minTier,
        public int $minOrder,
        public ?int $withinDays,
        public ?ReferralReward $referrerReward,
        public ?ReferralReward $memberReward,
        public int $yearlyCap,
        public array $checks,
    ) {}

    /**
     * Before staff save any: off, with the prototype's limits and no rewards chosen.
     */
    public static function defaults(): self
    {
        return new self(false, null, self::DEFAULT_MIN_ORDER, self::DEFAULT_WITHIN_DAYS, null, null, self::DEFAULT_YEARLY_CAP, [ReferralCheck::Phone, ReferralCheck::Device]);
    }

    public static function of(ReferralRules $row): self
    {
        return new self(
            $row->enabled,
            $row->min_tier,
            $row->min_order,
            $row->within_days,
            ReferralReward::from($row->referrer_reward),
            ReferralReward::from($row->member_reward),
            $row->yearly_cap,
            array_values(array_filter(array_map(fn (string $check): ?ReferralCheck => ReferralCheck::tryFrom($check), $row->checks))),
        );
    }

    /**
     * From the fields as toArray() gives them, as the Change Log keeps them too.
     *
     * @param  array{enabled: bool, min_tier: string|null, min_order: int, within_days: int|null, referrer_reward: array<string, mixed>|null, member_reward: array<string, mixed>|null, yearly_cap: int, checks: list<string>}  $fields
     */
    public static function fromArray(array $fields): self
    {
        return new self(
            (bool) $fields['enabled'],
            $fields['min_tier'],
            (int) $fields['min_order'],
            $fields['within_days'] === null ? null : (int) $fields['within_days'],
            ReferralReward::from($fields['referrer_reward']),
            ReferralReward::from($fields['member_reward']),
            (int) $fields['yearly_cap'],
            // In the checks' own order, whatever order they came in.
            array_values(array_filter(ReferralCheck::cases(), fn (ReferralCheck $check): bool => in_array($check->value, $fields['checks'], true))),
        );
    }

    /**
     * What a referral keeps of them when the friend joins: what it takes to qualify, and what each side gets.
     *
     * @return array{min_order: int, within_days: int|null, referrer_reward: array<string, mixed>|null, member_reward: array<string, mixed>|null, yearly_cap: int}
     */
    public function snapshot(): array
    {
        return [
            'min_order' => $this->minOrder,
            'within_days' => $this->withinDays,
            'referrer_reward' => $this->referrerReward?->toArray(),
            'member_reward' => $this->memberReward?->toArray(),
            'yearly_cap' => $this->yearlyCap,
        ];
    }

    public function checks(ReferralCheck $check): bool
    {
        return in_array($check, $this->checks, true);
    }

    /**
     * As the pages read and the form sends them.
     *
     * @return array{enabled: bool, min_tier: string|null, min_order: int, within_days: int|null, referrer_reward: array<string, mixed>|null, member_reward: array<string, mixed>|null, yearly_cap: int, checks: list<string>}
     */
    public function toArray(): array
    {
        return [
            'enabled' => $this->enabled,
            'min_tier' => $this->minTier,
            'min_order' => $this->minOrder,
            'within_days' => $this->withinDays,
            'referrer_reward' => $this->referrerReward?->toArray(),
            'member_reward' => $this->memberReward?->toArray(),
            'yearly_cap' => $this->yearlyCap,
            'checks' => array_map(fn (ReferralCheck $check): string => $check->value, $this->checks),
        ];
    }
}
