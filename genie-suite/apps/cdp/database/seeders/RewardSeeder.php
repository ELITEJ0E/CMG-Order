<?php

namespace Database\Seeders;

use App\Customer\BusinessDay;
use App\Customer\Loyalty\ProgrammeVersion;
use App\Customer\Rewards\Reward;
use App\Customer\Vouchers\Voucher;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\CurrentTenant;
use Illuminate\Database\Seeder;

/**
 * Dev data for Tenant 3, Hungry House (slice 13d): an RM3-off Voucher offered for 20 points in the mobile app's reward
 * shop to every Member, and the same Voucher for 10 points to the programme's top Tier only (slice 13e)
 * (infra/fake-pos/fake_mobile_app.py runs it). Run on demand:
 *
 *     php artisan db:seed --class=RewardSeeder
 *
 * Running it again changes nothing while the Rewards are on sale. Once their Voucher has expired or was ended, it makes
 * a new Voucher and Rewards.
 */
class RewardSeeder extends Seeder
{
    private const TENANT_ID = 3;

    public const NAME = 'RM3 off (seeded reward)';

    public const POINTS = 20;

    public const TOP_TIER_NAME = 'RM3 off (seeded reward, top Tier)';

    public const TOP_TIER_POINTS = 10;

    public function run(CurrentTenant $tenant): void
    {
        $hungryHouse = Tenant::query()->findOrFail(self::TENANT_ID);
        $staff = User::query()->where('tenant_id', $hungryHouse->id)->orderBy('id')->first()
            ?? User::factory()->create(['tenant_id' => $hungryHouse->id, 'name' => 'Seeded Staff', 'email' => 'seeded-staff@genie.test']);

        $tenant->run($hungryHouse->id, function () use ($staff): void {
            $onSale = Reward::query()->whereIn('name', [self::NAME, self::TOP_TIER_NAME])->with('voucher')->get()
                ->filter(fn (Reward $reward): bool => $reward->onSale())->keyBy('name');
            $every = $onSale->get(self::NAME) ?? $this->reward(self::NAME, self::POINTS, null, $this->voucher($staff), $staff);
            $tiers = ProgrammeVersion::current()->tierList();
            $top = $onSale->get(self::TOP_TIER_NAME) ?? $this->reward(self::TOP_TIER_NAME, self::TOP_TIER_POINTS, [end($tiers)->code], $every->voucher, $staff);

            $this->report($every);
            $this->report($top);
        });
    }

    private function voucher(User $staff): Voucher
    {
        $today = now(BusinessDay::TIMEZONE)->startOfDay();

        return Voucher::query()->create([
            'name' => self::NAME,
            'description' => 'RM3 off any bill at any Hungry House outlet.',
            'discount_type' => 'amount',
            'amount' => 300,
            'min_spend' => 0,
            'valid_from' => $today->toDateString(),
            'valid_until' => $today->addDays(90)->toDateString(),
            'created_by' => $staff->id,
        ]);
    }

    /**
     * @param  list<string>|null  $tiers
     */
    private function reward(string $name, int $points, ?array $tiers, Voucher $voucher, User $staff): Reward
    {
        return Reward::query()->create([
            'voucher_id' => $voucher->id,
            'name' => $name,
            'description' => $voucher->description,
            'points' => $points,
            'active' => true,
            'tiers' => $tiers,
            'created_by' => $staff->id,
        ])->setRelation('voucher', $voucher);
    }

    /**
     * The fake mobile app reads the top-Tier Reward's ID from this line.
     */
    private function report(Reward $reward): void
    {
        $who = $reward->tiers === null ? 'every Member' : 'Tier '.implode(', ', $reward->tiers);

        $this->command?->info("Reward {$reward->id} is on sale for {$reward->points} points to {$who}.");
    }
}
