<?php

namespace Database\Factories;

use App\Customer\Members\Channel;
use App\Customer\Members\ConsentSource;
use App\Customer\Members\JoinSource;
use App\Customer\Members\Member;
use App\Customer\Members\MemberConsent;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Member>
 */
class MemberFactory extends Factory
{
    protected $model = Member::class;

    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'phone' => '601'.fake()->unique()->numerify('########'),
            'first_name' => fake()->firstName(),
            'last_name' => fake()->lastName(),
            'email' => fake()->unique()->safeEmail(),
            'join_source' => JoinSource::Pos,
            'joined_outlet_id' => 'outlet-1',
        ];
    }

    /**
     * Anonymised (ADR-043): soft deleted with no personal data on the row. The archive row is left out; anonymise through
     * AnonymiseMember when a test needs it.
     */
    public function anonymised(): static
    {
        return $this->state(fn (): array => [
            'phone' => null, 'first_name' => null, 'last_name' => null, 'email' => null, 'deleted_at' => now(),
        ]);
    }

    /**
     * A consent row per given channel, as POS staff recorded them at sign-up.
     *
     * @param  array<string, bool>  $consent  Granted or refused, by channel.
     */
    public function withConsent(array $consent): static
    {
        return $this->afterCreating(function (Member $member) use ($consent): void {
            foreach ($consent as $channel => $granted) {
                (new MemberConsent)->forceFill([
                    'tenant_id' => $member->tenant_id,
                    'member_id' => $member->id,
                    'channel' => Channel::from($channel),
                    'granted' => $granted,
                    'source' => ConsentSource::Pos,
                    'outlet_id' => $member->joined_outlet_id ?? 'outlet-1',
                    'pos_staff_id' => 'staff-1',
                    'recorded_at' => $member->created_at,
                ])->save();
            }
        });
    }
}
