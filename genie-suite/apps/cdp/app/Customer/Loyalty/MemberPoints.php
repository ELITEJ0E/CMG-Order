<?php

namespace App\Customer\Loyalty;

use App\Customer\CustomerModel;
use App\Tenancy\BelongsToTenant;
use App\Tenancy\CurrentTenant;
use Illuminate\Support\Carbon;

/**
 * A Member's standing in the programme: their balance and their tier. Every change to a Member's points locks this
 * row first, so two terminals cannot spend the same points and the ledger's running balance stays exact.
 *
 * @property int $id
 * @property int $tenant_id
 * @property string $member_id
 * @property int $balance may be negative (D7)
 * @property string|null $tier a tier code, null until the Member first earns or is reviewed
 * @property Carbon|null $tier_reached_on
 * @property Carbon|null $tier_review_on
 */
class MemberPoints extends CustomerModel
{
    use BelongsToTenant;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'balance' => 'integer',
            'tier_reached_on' => 'date:Y-m-d',
            'tier_review_on' => 'date:Y-m-d',
        ];
    }

    /**
     * The Member's row, created when they have none, locked until the transaction ends.
     */
    public static function lockFor(string $memberId): self
    {
        self::query()->insertOrIgnore([
            'tenant_id' => app(CurrentTenant::class)->id(),
            'member_id' => $memberId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return self::query()->where('member_id', $memberId)->lockForUpdate()->sole();
    }
}
