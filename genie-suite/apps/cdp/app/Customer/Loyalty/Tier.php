<?php

namespace App\Customer\Loyalty;

/**
 * A level of a Tenant's loyalty programme (D2, HITL 35). A Member reaches it once their qualifying points in the
 * period the programme counts reach `fromPoints`, and while they are on it they earn at the base rate times its
 * multiplier (D1, D8). Qualifying points are an order's base points: the base rate without any tier's multiplier.
 *
 * Its rewards and perk (HITL 40): a Voucher on reaching it, one in the Member's birthday month and one each month,
 * which the loyalty engine gives (TierRewards), and a perk Members read beside the tier. A tier saved before them has
 * none.
 */
final readonly class Tier
{
    public function __construct(
        public string $code,
        public string $name,
        public int $fromPoints,
        /** 12500 is 1.25×. */
        public int $multiplierBp,
        /** The Voucher a Member is given on reaching the tier; never on the first, which everyone starts at. */
        public ?int $rewardUp = null,
        /** The Voucher a Member on the tier is given in their birthday month. */
        public ?int $rewardBirthday = null,
        /** The Voucher a Member on the tier is given each month. */
        public ?int $rewardMonthly = null,
        /** What the tier gives that no Voucher does, in a few words Members read: "Free upsize on drinks". */
        public ?string $perk = null,
    ) {}

    /**
     * @param  array{code: string, name: string, from_points: int, multiplier_bp: int, reward_up?: int|null, reward_birthday?: int|null, reward_monthly?: int|null, perk?: string|null}  $tier
     */
    public static function fromArray(array $tier): self
    {
        $voucher = fn (string $key): ?int => isset($tier[$key]) ? (int) $tier[$key] : null;

        return new self(
            $tier['code'],
            $tier['name'],
            (int) $tier['from_points'],
            (int) $tier['multiplier_bp'],
            $voucher('reward_up'),
            $voucher('reward_birthday'),
            $voucher('reward_monthly'),
            isset($tier['perk']) && $tier['perk'] !== '' ? (string) $tier['perk'] : null,
        );
    }

    /**
     * @return array{code: string, name: string, from_points: int, multiplier_bp: int, reward_up: int|null, reward_birthday: int|null, reward_monthly: int|null, perk: string|null}
     */
    public function toArray(): array
    {
        return [
            'code' => $this->code,
            'name' => $this->name,
            'from_points' => $this->fromPoints,
            'multiplier_bp' => $this->multiplierBp,
            'reward_up' => $this->rewardUp,
            'reward_birthday' => $this->rewardBirthday,
            'reward_monthly' => $this->rewardMonthly,
            'perk' => $this->perk,
        ];
    }

    /**
     * The tier's Voucher for the reward.
     */
    public function reward(TierRewardKind $kind): ?int
    {
        return match ($kind) {
            TierRewardKind::Up => $this->rewardUp,
            TierRewardKind::Birthday => $this->rewardBirthday,
            TierRewardKind::Monthly => $this->rewardMonthly,
        };
    }
}
