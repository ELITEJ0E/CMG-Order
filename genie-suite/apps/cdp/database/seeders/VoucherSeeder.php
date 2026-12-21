<?php

namespace Database\Seeders;

use App\Customer\BusinessDay;
use App\Customer\Members\Member;
use App\Customer\Offers\IssueSource;
use App\Customer\Vouchers\MemberVoucher;
use App\Customer\Vouchers\MemberVoucherStatus;
use App\Customer\Vouchers\Voucher;
use App\Customer\Vouchers\VoucherWallets;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\CurrentTenant;
use Illuminate\Database\Seeder;

/**
 * Dev data for Tenant 3, Hungry House (slice 7): an RM5-off Voucher in every Member's Wallet, for the mobile app to
 * use (infra/fake-pos/fake_mobile_app.py runs it after signing a new Member in). Run on demand:
 *
 *     php artisan db:seed --class=VoucherSeeder
 *
 * It issues through the Customer API's Wallets, as a Campaign does, at once, with a fresh key each run. An issue gives
 * a copy whatever a Member holds (slice 13e, D2), so it issues only to the Members without an unused copy, and running
 * it again adds none to theirs. Once the Voucher has expired or was ended, it makes a new one.
 */
class VoucherSeeder extends Seeder
{
    private const TENANT_ID = 3;

    private const NAME = 'RM5 off (seeded)';

    public function run(CurrentTenant $tenant, VoucherWallets $wallets): void
    {
        $hungryHouse = Tenant::query()->findOrFail(self::TENANT_ID);
        $staff = User::query()->where('tenant_id', $hungryHouse->id)->orderBy('id')->first()
            ?? User::factory()->create(['tenant_id' => $hungryHouse->id, 'name' => 'Seeded Staff', 'email' => 'seeded-staff@genie.test']);

        $tenant->run($hungryHouse->id, function () use ($wallets, $staff): void {
            $today = now(BusinessDay::TIMEZONE)->startOfDay();
            $voucher = Voucher::query()->live()->where('name', self::NAME)->latest('id')->get()
                ->first(fn (Voucher $voucher): bool => $voucher->isIssuable())
                ?? Voucher::query()->create([
                    'name' => self::NAME,
                    'description' => 'RM5 off a bill of RM20 or more, at any Hungry House outlet.',
                    'discount_type' => 'amount',
                    'amount' => 500,
                    'min_spend' => 2000,
                    'valid_from' => $today->toDateString(),
                    'valid_until' => $today->addDays(90)->toDateString(),
                    'created_by' => $staff->id,
                ]);

            $holding = MemberVoucher::query()->where('voucher_id', $voucher->id)->where('status', MemberVoucherStatus::Unused)->select('member_id');
            $result = $wallets->issue(
                $voucher->id,
                Member::query()->whereNotIn('id', $holding)->pluck('id')->all(),
                IssueSource::seeded('Every Member without one (seeded)', $staff->id),
            );

            $this->command?->info("Voucher {$voucher->id}: issued {$result['issued']} to the Members without an unused copy.");
        });
    }
}
