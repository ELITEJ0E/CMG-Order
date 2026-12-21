<?php

namespace Database\Seeders;

use App\Customer\CustomerDatabase;
use App\Models\Tenant;
use App\Segments\SyncPrebuiltSegments;
use Illuminate\Database\Seeder;

/**
 * Dev data for timing All Members at scale (slice 15): a scratch Tenant, 9000 "Benchmark 500k", with 500,000 Members
 * as All Members reads them: their consent, points and tier, and the rhythm of their Visits. No orders are seeded, so
 * a profile shows its facts without a Visits history. Run on demand:
 *
 *     php artisan db:seed --class=MemberBenchmarkSeeder
 *
 * It seeds only a Tenant with no Members, so running it twice changes nothing. The rows are made in SQL, since
 * Eloquent would take hours over 500,000, and their figures are spread so that each filter and sort has work to do.
 *
 * To remove it, delete Tenant 9000's rows from both databases, child tables first. `segment_versions` refuses
 * deletes, so its Prebuilt Segments go in a transaction with `set local session_replication_role = replica`.
 */
class MemberBenchmarkSeeder extends Seeder
{
    public const int TENANT_ID = 9000;

    private const int MEMBERS = 500_000;

    public function run(): void
    {
        $tenant = Tenant::query()->find(self::TENANT_ID)
            ?? tap((new Tenant)->forceFill(['id' => self::TENANT_ID, 'name' => 'Benchmark 500k']))->save();
        SyncPrebuiltSegments::forTenant($tenant->id);

        $db = CustomerDatabase::connection();
        if ($db->table('members')->where('tenant_id', self::TENANT_ID)->exists()) {
            $this->command->warn("{$tenant->name} already has Members. Nothing was seeded.");

            return;
        }

        $bindings = ['tenant' => self::TENANT_ID, 'members' => self::MEMBERS];

        CustomerDatabase::transaction(function () use ($db, $bindings): void {
            // Who they are: names from short lists, most with an email, a birthday and a gender, joined over 18 months.
            $db->statement(<<<'SQL'
                insert into members (id, tenant_id, phone, first_name, last_name, email, birthday, gender, join_source,
                    joined_outlet_id, created_at, updated_at, phone_verified_at, opt_out_code)
                select gen_random_uuid(), :tenant, '601' || lpad(i::text, 8, '0'),
                    (array['Aishah','Wei Ling','Ravi','Nurul','Jason','Siti','Kumar','Mei','Hafiz','Priya'])[1 + i % 10],
                    (array['Rahman','Tan','Subramaniam','Lim','Abdullah','Wong','Nair','Ong','Ismail','Chong','Lee'])[1 + i % 11],
                    case when i % 5 <> 0 then 'member' || i || '@bench.test' end,
                    case when i % 4 <> 0 then date '1970-01-01' + (i::bigint * 7919 % 14000)::int end,
                    case when i % 3 <> 0 then (array['female','male','other'])[1 + i % 7 % 3] end,
                    (array['pos','pos','mini_program','app'])[1 + i % 4],
                    (array['HH-BANGSAR','HH-SS15','HH-MIDVALLEY'])[1 + i % 3],
                    joined, joined, joined,
                    'Z' || lpad(i::text, 9, '0')
                from generate_series(1, :members) as i,
                    lateral (select now() - make_interval(mins => (i::bigint * 7907 % 788400)::int) as joined) as j
                SQL, $bindings);

            // Consent as given at sign-up: SMS from most, email and WhatsApp from fewer. The trigger keeps the current.
            $db->statement(<<<'SQL'
                insert into member_consents (tenant_id, member_id, channel, granted, source, recorded_at)
                select members.tenant_id, members.id, channel, true, 'pos', members.created_at
                from members
                cross join lateral (values ('sms', 3), ('email', 2), ('whatsapp', 5)) as c(channel, every)
                where members.tenant_id = :tenant and abs(hashtext(members.id::text || channel)) % every = 0
                SQL, ['tenant' => self::TENANT_ID]);

            $db->statement(<<<'SQL'
                insert into member_points (tenant_id, member_id, balance, tier, tier_reached_on, created_at, updated_at)
                select tenant_id, id, abs(hashtext(id::text)) % 5000,
                    (array['BRONZE','BRONZE','BRONZE','SILVER','SILVER','GOLD'])[1 + abs(hashtext(id::text)) % 6],
                    created_at::date, created_at, created_at
                from members where tenant_id = :tenant
                SQL, ['tenant' => self::TENANT_ID]);

            // Three in four have visited: between 1 and 40 Visits, the latest within the last year.
            $db->statement(<<<'SQL'
                insert into member_rhythms (member_id, tenant_id, days_visited, visits, first_visit_on, last_visit_on,
                    usual_gap_days, lapses_on, spent, updated_at)
                select id, tenant_id, visits, visits, first_on, last_on, gap,
                    case when gap is not null then last_on + (gap * 2)::int end, visits * (1500 + h % 4000), now()
                from (
                    select id, tenant_id, h, 1 + h % 40 as visits, created_at::date as first_on,
                        greatest(created_at::date, current_date - h % 365) as last_on
                    from (select id, tenant_id, created_at, abs(hashtext(id::text || 'r')) as h from members
                        where tenant_id = :tenant) as m
                    where h % 4 <> 0
                ) as v,
                lateral (select case when visits > 1 then round((last_on - first_on)::numeric / (visits - 1), 1) end as gap) as g
                SQL, ['tenant' => self::TENANT_ID]);
        });

        $this->command->info('Seeded '.number_format(self::MEMBERS).' Members for Tenant '.self::TENANT_ID.'.');
    }
}
