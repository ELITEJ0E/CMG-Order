<?php

namespace Database\Seeders;

use App\Customer\CustomerDatabase;
use App\Customer\Members\AddressLabel;
use App\Customer\Members\AuditAction;
use App\Customer\Members\Channel;
use App\Customer\Members\ConsentSource;
use App\Customer\Members\Gender;
use App\Customer\Members\JoinSource;
use App\Customer\Members\MalaysianState;
use App\Customer\Members\Member;
use App\Customer\Members\MemberAddress;
use App\Customer\Members\MemberAudit;
use App\Customer\Members\MemberConsent;
use App\Customer\Orders\PaymentMethod;
use App\Customer\Orders\PosOrder;
use App\Customer\Orders\PosOrderLine;
use App\Customer\Orders\PosOrderPayment;
use App\Models\Tenant;
use App\Models\User;
use App\Segments\SyncPrebuiltSegments;
use App\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Faker\Factory as Faker;
use Faker\Generator;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Dev data for Tenant 3, Hungry House: 200 Members signed up at its Genie POS outlets over the last 18 months, with
 * the consent they gave, their Visits and Walk-in orders with the items on them, the delivery addresses of its
 * regulars, and a few edits and exports. Run on demand:
 *
 *     php artisan db:seed --class=MemberSeeder
 *
 * It seeds only a Tenant with no Members, so running it twice changes nothing.
 */
class MemberSeeder extends Seeder
{
    private const TENANT_ID = 3;

    private const MEMBERS = 200;

    private const WALK_INS = 300;

    private const OUTLETS = ['HH-BANGSAR', 'HH-SS15', 'HH-MIDVALLEY'];

    /**
     * Each main and the drink most people have with it, so Frequently Bought Together finds pairs (HITL 3 group A, A4).
     */
    private const MAINS = [
        'NASI-LEMAK' => 'TEH-TARIK',
        'MEE-GORENG' => 'ICE-LEMON-TEA',
        'CHICKEN-RICE' => 'BARLEY',
        'ROTI-CANAI' => 'KOPI-O',
        'LAKSA' => 'SIRAP-BANDUNG',
        'FRIED-RICE' => 'ICE-LEMON-TEA',
    ];

    private const SIDES = ['KUIH', 'SATAY', 'CURRY-PUFF', 'FRIES'];

    /** The set sold as a combo: its items never make a pair. */
    private const SET = ['SET-BREAKFAST', ['ROTI-CANAI', 'TEH-TARIK']];

    /** Where its regulars live and work, near its outlets: a city, its state, its postcodes and streets. */
    private const PLACES = [
        ['Kuala Lumpur', MalaysianState::KualaLumpur, ['59100', '59000', '50450'], ['Jalan Telawi 3', 'Jalan Maarof', 'Jalan Kerinchi']],
        ['Petaling Jaya', MalaysianState::Selangor, ['46000', '47400', '47800'], ['Jalan SS 2/24', 'Jalan PJU 1/3', 'Jalan 14/22']],
        ['Subang Jaya', MalaysianState::Selangor, ['47500', '47610'], ['Jalan SS 15/4', 'Jalan USJ 9/5', 'Persiaran Kewajipan']],
        ['Shah Alam', MalaysianState::Selangor, ['40000', '40150'], ['Jalan Plumbum', 'Persiaran Damai']],
        ['Puchong', MalaysianState::Selangor, ['47100'], ['Jalan Puteri 2/4', 'Jalan Kenari 5']],
        ['Putrajaya', MalaysianState::Putrajaya, ['62000'], ['Jalan P11']],
    ];

    private Generator $faker;

    /** @var array<string, true> */
    private array $phones = [];

    /** @var list<array<string, mixed>> */
    private array $orders = [];

    /**
     * Draws the orders' items and Voucher discounts, apart from `$faker`, so they change none of its other draws.
     */
    private Generator $baskets;

    /** @var list<array<string, mixed>> */
    private array $lines = [];

    /**
     * Draws the delivery addresses, apart from `$faker`, so they change none of its other draws.
     */
    private Generator $places;

    /**
     * Draws how each order was paid, apart from `$faker`, so it changes none of its other draws.
     */
    private Generator $payers;

    /** @var list<array<string, mixed>> */
    private array $payments = [];

    /** @var array<string, string> each Member's usual way to pay */
    private array $habits = [];

    public function run(CurrentTenant $tenant): void
    {
        $this->faker = Faker::create('ms_MY');
        $this->faker->seed(self::TENANT_ID);
        $this->baskets = Faker::create('ms_MY');
        $this->baskets->seed(self::TENANT_ID + 1);
        $this->places = Faker::create('ms_MY');
        $this->places->seed(self::TENANT_ID + 2);
        $this->payers = Faker::create('ms_MY');
        $this->payers->seed(self::TENANT_ID + 3);

        $hungryHouse = Tenant::query()->find(self::TENANT_ID)
            ?? tap((new Tenant)->forceFill(['id' => self::TENANT_ID, 'name' => 'Hungry House']))->save();

        // Genie's Prebuilt Segments, which a Tenant otherwise gets at its first sign-in (slice 8b).
        SyncPrebuiltSegments::forTenant($hungryHouse->id);

        $tenant->run($hungryHouse->id, function () use ($hungryHouse): void {
            if (Member::query()->exists()) {
                $this->command->warn("{$hungryHouse->name} already has Members. Nothing was seeded.");

                return;
            }

            CustomerDatabase::transaction(function () use ($hungryHouse): void {
                foreach (range(1, self::MEMBERS) as $_) {
                    $member = $this->signUp($this->uniquePhone());
                    foreach (range(1, $this->faker->numberBetween(0, 12)) as $visit) {
                        $this->order($member, $visit === 1 ? CarbonImmutable::parse($member->created_at) : null);
                    }
                }
                foreach (range(1, self::WALK_INS) as $_) {
                    $this->order(null);
                }

                foreach (array_chunk($this->orders, 500) as $rows) {
                    PosOrder::query()->insert($rows);
                }
                foreach (array_chunk($this->lines, 500) as $rows) {
                    PosOrderLine::query()->insert($rows);
                }
                foreach (array_chunk($this->payments, 500) as $rows) {
                    PosOrderPayment::query()->insert($rows);
                }

                $this->addresses();
                $this->audits($this->staff($hungryHouse));
            });

            $this->command->info(sprintf('Seeded %d Members and %d orders for %s.', self::MEMBERS, count($this->orders), $hungryHouse->name));
        });
    }

    /**
     * The Tenant's first user, or a stand-in until someone from the Tenant signs in. Only the audit trail needs one:
     * Members join at POS.
     */
    private function staff(Tenant $tenant): User
    {
        return User::query()->where('tenant_id', $tenant->id)->orderBy('id')->first()
            ?? User::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Seeded Staff', 'email' => 'seeded-staff@genie.test']);
    }

    /** Signed up at a till: a consent row for every channel, ticked by default, so most stay granted (ADR-023). */
    private function signUp(string $phone): Member
    {
        $joinedAt = CarbonImmutable::now()->subMinutes($this->faker->numberBetween(30, 60 * 24 * 540));
        $outlet = $this->faker->randomElement(self::OUTLETS);
        $staff = 'STF-'.$this->faker->numberBetween(1, 8);
        $firstName = $this->faker->firstName();
        $withEmail = $this->faker->boolean(60);

        $member = new Member([
            'phone' => $phone,
            'first_name' => $firstName,
            'last_name' => $this->faker->boolean(85) ? $this->faker->lastName() : null,
            'email' => $withEmail ? Str::lower(Str::ascii($firstName)).$this->faker->unique()->numberBetween(1, 9999).'@example.com' : null,
            'birthday' => $this->faker->boolean(40) ? $this->faker->dateTimeBetween('-65 years', '-16 years')->format('Y-m-d') : null,
            'gender' => $this->faker->boolean(50) ? $this->faker->randomElement(Gender::cases()) : null,
        ]);
        $member->forceFill([
            'join_source' => JoinSource::Pos,
            'joined_outlet_id' => $outlet,
            'created_at' => $joinedAt,
            'updated_at' => $joinedAt,
        ])->save();

        foreach (Channel::cases() as $channel) {
            (new MemberConsent)->forceFill([
                'member_id' => $member->id,
                'channel' => $channel,
                'granted' => $this->agrees($member, $channel),
                'source' => ConsentSource::Pos,
                'outlet_id' => $outlet,
                'pos_staff_id' => $staff,
                'recorded_at' => $joinedAt,
            ])->save();
        }

        return $member;
    }

    private function agrees(Member $member, Channel $channel): bool
    {
        return match ($channel) {
            Channel::Sms => $this->faker->boolean(92),
            Channel::Whatsapp => $this->faker->boolean(88),
            Channel::Email => $member->email !== null && $this->faker->boolean(90),
            // Push is the mobile app's to ask, and POS Members have no app yet.
            Channel::Push => false,
        };
    }

    /**
     * A completed order: a Visit when it has a Member, at their sign-up or some time after, otherwise a Walk-in in
     * the last 18 months. A few were captured offline, and a few voided afterwards.
     */
    private function order(?Member $member, ?CarbonImmutable $at = null): void
    {
        $from = $member === null ? CarbonImmutable::now()->subMonths(18) : CarbonImmutable::parse($member->created_at);
        $at ??= CarbonImmutable::createFromTimestamp($this->faker->numberBetween($from->getTimestamp(), CarbonImmutable::now()->getTimestamp()));
        $voided = $this->faker->boolean(3);

        $this->orders[] = [
            'tenant_id' => self::TENANT_ID,
            'pos_order_id' => sprintf('ORD-%06d', count($this->orders) + 1),
            'member_id' => $member?->id,
            'order_version' => $voided ? 2 : 1,
            'outlet_id' => $member?->joined_outlet_id !== null && $this->faker->boolean(70) ? $member->joined_outlet_id : $this->faker->randomElement(self::OUTLETS),
            'business_date' => $at->setTimezone('Asia/Kuala_Lumpur')->toDateString(),
            'completed_at' => $at,
            'channel' => 'pos',
            'order_type' => $this->faker->randomElement(['dine_in', 'dine_in', 'takeaway', 'delivery']),
            // A 10% service charge on the items, and no SST.
            'gross' => $gross = $this->faker->numberBetween(8, 250) * 100 + $this->faker->randomElement([0, 50, 90]),
            'voucher_discount' => 0,
            'collected' => (int) round($gross * 1.1),
            'currency' => 'MYR',
            'captured_offline' => $this->faker->boolean(5),
            'voided_at' => $voided ? $at->addMinutes(20) : null,
            'created_at' => $at,
            'updated_at' => $voided ? $at->addMinutes(20) : $at,
        ];
        $this->basket(array_key_last($this->orders));
        $this->pay($this->orders[array_key_last($this->orders)]);
    }

    /**
     * How the order was paid (POS contract v0.8): a Member mostly their usual way, one order in ten split with cash.
     *
     * @param  array<string, mixed>  $order
     */
    private function pay(array $order): void
    {
        $methods = [PaymentMethod::Ewallet, PaymentMethod::Ewallet, PaymentMethod::Card, PaymentMethod::Card, PaymentMethod::Cash, PaymentMethod::DuitNow];
        $usual = $order['member_id'] === null ? null
            : ($this->habits[$order['member_id']] ??= $this->payers->randomElement($methods)->value);
        $method = $usual !== null && $this->payers->boolean(75) ? $usual : $this->payers->randomElement($methods)->value;
        $cash = $method !== PaymentMethod::Cash->value && $order['collected'] > 2000 && $this->payers->boolean(10)
            ? $this->payers->numberBetween(1, intdiv($order['collected'], 2000)) * 1000
            : 0;

        $paid = $cash > 0 ? [[$method, $order['collected'] - $cash], [PaymentMethod::Cash->value, $cash]] : [[$method, $order['collected']]];
        foreach ($paid as $position => [$paidWith, $amount]) {
            $this->payments[] = [
                'tenant_id' => self::TENANT_ID, 'pos_order_id' => $order['pos_order_id'], 'order_version' => $order['order_version'],
                'position' => $position + 1, 'method' => $paidWith, 'provider' => null, 'amount' => $amount,
            ];
        }
    }

    /**
     * The order's items, which share its Gross Sales: a main, mostly with its usual drink, sometimes a side; now and
     * then the breakfast set as a combo. One Member order in eight took a Voucher's discount off what it collected.
     */
    private function basket(int $index): void
    {
        $order = &$this->orders[$index];
        $main = $this->baskets->randomElement(array_keys(self::MAINS));
        $items = match (true) {
            $this->baskets->boolean(10) => array_map(fn (string $item): array => [$item, self::SET[0]], self::SET[1]),
            default => array_map(fn (string $item): array => [$item, null], array_values(array_filter([
                $main,
                $this->baskets->boolean(65) ? self::MAINS[$main] : ($this->baskets->boolean(40) ? $this->baskets->randomElement(array_unique(self::MAINS)) : null),
                $this->baskets->boolean(30) ? $this->baskets->randomElement(self::SIDES) : null,
            ]))),
        };

        $share = intdiv($order['gross'], count($items));
        foreach ($items as $position => [$item, $combo]) {
            $net = $position === array_key_last($items) ? $order['gross'] - $share * $position : $share;
            $this->lines[] = [
                'tenant_id' => self::TENANT_ID, 'pos_order_id' => $order['pos_order_id'], 'order_version' => $order['order_version'],
                'position' => $position + 1, 'line_id' => 'L'.($position + 1), 'item_id' => $item,
                'category_id' => array_key_exists($item, self::MAINS) ? 'MAINS' : (in_array($item, self::SIDES, true) ? 'SIDES' : 'DRINKS'),
                'combo_id' => $combo, 'qty' => 1, 'unit_price' => $net, 'net' => $net,
            ];
        }

        if ($order['member_id'] !== null && $this->baskets->boolean(12)) {
            $order['voucher_discount'] = min(1000, intdiv($order['gross'], 5));
            $order['collected'] = (int) round(($order['gross'] - $order['voucher_discount']) * 1.1);
        }
    }

    /**
     * Delivery addresses (HITL 11), as the regulars added them in the app since: most who ordered three times or more
     * keep one to three, the first their primary.
     */
    private function addresses(): void
    {
        $orders = array_count_values(array_filter(array_column($this->orders, 'member_id')));
        $rows = [];

        foreach (Member::query()->orderBy('number')->get(['id', 'created_at']) as $member) {
            if (($orders[$member->id] ?? 0) < 3 || $this->places->boolean(25)) {
                continue;
            }

            $labels = array_slice(AddressLabel::cases(), 0, $this->places->numberBetween(1, 3));
            foreach ($labels as $position => $label) {
                [$city, $state, $postcodes, $streets] = $this->places->randomElement(self::PLACES);
                $at = CarbonImmutable::createFromTimestamp($this->places->numberBetween($member->created_at->getTimestamp(), CarbonImmutable::now()->getTimestamp()));
                $rows[] = [
                    'id' => (string) Str::uuid(),
                    'tenant_id' => self::TENANT_ID,
                    'member_id' => $member->id,
                    'label' => $label->value,
                    'line1' => $this->places->numberBetween(1, 88).', '.$this->places->randomElement($streets),
                    'line2' => $this->places->boolean(30) ? 'Unit '.$this->places->numberBetween(1, 30).'-'.$this->places->numberBetween(1, 12) : null,
                    'postcode' => $this->places->randomElement($postcodes),
                    'city' => $city,
                    'state' => $state->value,
                    'is_primary' => $position === 0,
                    'created_at' => $at,
                    'updated_at' => $at,
                ];
            }
        }

        foreach (array_chunk($rows, 500) as $chunk) {
            MemberAddress::query()->insert($chunk);
        }
    }

    /** A few corrections (one of them a new phone) and a PDPA export. */
    private function audits(User $staff): void
    {
        $members = Member::query()->oldest()->limit(4)->get();

        foreach ($members as $index => $member) {
            $at = CarbonImmutable::parse($member->created_at)->addDays(10);
            $changes = ['fields' => $index === 0 ? ['phone'] : ['email', 'birthday']];

            if ($index === 0) {
                $changes['phone'] = ['from' => $member->phone, 'to' => $this->uniquePhone()];
                $member->forceFill(['phone' => $changes['phone']['to']])->save();
            }

            $this->audit($member, $staff, AuditAction::Edited, $changes, $at);
        }

        $this->audit($members->last(), $staff, AuditAction::Exported, null, CarbonImmutable::now()->subDays(3));
    }

    /** @param  array<string, mixed>|null  $changes */
    private function audit(Member $member, User $staff, AuditAction $action, ?array $changes, CarbonImmutable $at): void
    {
        (new MemberAudit)->forceFill([
            'member_id' => $member->id,
            'user_id' => $staff->id,
            'action' => $action,
            'changes' => $changes,
            'recorded_at' => $at,
        ])->save();
    }

    private function uniquePhone(): string
    {
        do {
            $phone = '601'.$this->faker->numberBetween(0, 9).$this->faker->numerify('#######');
        } while (isset($this->phones[$phone]));

        $this->phones[$phone] = true;

        return $phone;
    }
}
