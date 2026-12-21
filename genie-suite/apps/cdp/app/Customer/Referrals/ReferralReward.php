<?php

namespace App\Customer\Referrals;

/**
 * What one side of a referral gets (CDP hi-fi v1.0 `referral-rules.html`, Rewards): a copy of a Voucher, given under
 * the Offers seam as any issue is, or points, in the programme's own unit.
 */
final readonly class ReferralReward
{
    private function __construct(public string $kind, public ?int $voucherId, public ?int $points) {}

    public static function voucher(int $voucherId): self
    {
        return new self('voucher', $voucherId, null);
    }

    public static function points(int $points): self
    {
        return new self('points', null, $points);
    }

    /**
     * @param  array{kind?: string, voucher_id?: int|null, points?: int|null}|null  $saved
     */
    public static function from(?array $saved): ?self
    {
        return match ($saved['kind'] ?? null) {
            'voucher' => isset($saved['voucher_id']) ? self::voucher((int) $saved['voucher_id']) : null,
            'points' => isset($saved['points']) ? self::points((int) $saved['points']) : null,
            default => null,
        };
    }

    /**
     * @return array{kind: string, voucher_id: int|null, points: int|null}
     */
    public function toArray(): array
    {
        return ['kind' => $this->kind, 'voucher_id' => $this->voucherId, 'points' => $this->points];
    }
}
