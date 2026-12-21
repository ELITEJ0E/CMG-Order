<?php

namespace Database\Factories;

use App\Customer\Members\Member;
use App\Customer\Orders\PosOrder;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PosOrder>
 */
class PosOrderFactory extends Factory
{
    protected $model = PosOrder::class;

    public function definition(): array
    {
        $completedAt = fake()->dateTimeBetween('-1 year');

        return [
            'tenant_id' => Tenant::factory(),
            'pos_order_id' => 'ORD-'.fake()->unique()->numerify('######'),
            'member_id' => null,
            'order_version' => 1,
            'outlet_id' => 'OUT-1',
            'business_date' => $completedAt->format('Y-m-d'),
            'completed_at' => $completedAt,
            'channel' => 'pos',
            'order_type' => 'dine_in',
            'gross' => $collected = fake()->numberBetween(500, 20000),
            'collected' => $collected,
            'currency' => 'MYR',
            'captured_offline' => false,
        ];
    }

    /** One of the Member's Visits. */
    public function visitOf(Member $member): static
    {
        return $this->state(['tenant_id' => $member->tenant_id, 'member_id' => $member->id]);
    }
}
