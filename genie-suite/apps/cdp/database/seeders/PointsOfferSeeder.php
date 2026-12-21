<?php

namespace Database\Seeders;

use App\Customer\BusinessDay;
use App\Customer\Members\Member;
use App\Customer\Offers\IssueSource;
use App\Customer\Offers\Offer;
use App\Customer\Offers\OfferIssue;
use App\Customer\Offers\OfferMember;
use App\Customer\Offers\Offers;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\CurrentTenant;
use Illuminate\Database\Seeder;

/**
 * Dev data for Tenant 3, Hungry House (slice 13g): a profile offer, 100 points for completing the profile in the app,
 * given to every Member whose profile is incomplete, for the mobile app to use (infra/fake-pos/fake_mobile_app.py).
 * Run on demand, with loyalty on:
 *
 *     php artisan db:seed --class=PointsOfferSeeder
 *
 * It gives it through the Customer API's Offers, as a Campaign's Broadcast does, to the Members no open seeded offer of
 * the same name has reached, so running it again reaches only Members who joined since.
 */
class PointsOfferSeeder extends Seeder
{
    private const TENANT_ID = 3;

    private const NAME = 'Complete your profile (seeded)';

    public function run(CurrentTenant $tenant, Offers $offers): void
    {
        $hungryHouse = Tenant::query()->findOrFail(self::TENANT_ID);
        $staff = User::query()->where('tenant_id', $hungryHouse->id)->orderBy('id')->first()
            ?? User::factory()->create(['tenant_id' => $hungryHouse->id, 'name' => 'Seeded Staff', 'email' => 'seeded-staff@genie.test']);

        $tenant->run($hungryHouse->id, function () use ($offers, $staff): void {
            if (! $offers->canOfferPoints()) {
                $this->command?->warn('Loyalty is off for Hungry House: turn it on, then seed the profile offer.');

                return;
            }

            $open = OfferIssue::query()->where('source_name', self::NAME)->where('ends_on', '>=', BusinessDay::today()->toDateString())->select('id');
            $reached = OfferMember::query()->whereIn('offer_issue_id', $open)->select('member_id');
            // A profile offer leaves complete profiles out, so they are never reached.
            $memberIds = Member::query()->whereNotIn('id', $reached)->where('profile_complete', false)->pluck('id')->all();

            if ($memberIds === []) {
                $this->command?->info(self::NAME.': every Member with an incomplete profile has it already.');

                return;
            }

            $issueId = $offers->give(Offer::profile(100, 30), $memberIds, IssueSource::seeded(self::NAME, $staff->id));
            $issue = OfferIssue::query()->findOrFail($issueId);
            $this->command?->info(self::NAME.": Offer Issue {$issueId} reached {$issue->issued} Members.");
        });
    }
}
