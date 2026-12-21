<?php

namespace Tests\Support;

use App\Warehouse\CampaignFigures;
use App\Warehouse\CampaignResults;
use App\Warehouse\FactsAsOf;
use App\Warehouse\GoalFigures;
use App\Warehouse\LifecycleHistory;
use App\Warehouse\LoyaltyHistory;
use App\Warehouse\MemberFacts;
use App\Warehouse\OrderHabits;
use App\Warehouse\ReachHistory;
use App\Warehouse\WarehouseDatabase;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Yaml\Yaml;

/**
 * The CDP's marts in the warehouse test database, created from dbt's contract for them, so the CDP's tests and dbt
 * cannot disagree on a column or a type (slice 8a).
 *
 * The warehouse connection signs in as the test database's own user rather than cdp_reader: the role's grants are
 * checked end to end against dbt's build, and here the connection's own read-only guard is. Rows are written through
 * a second connection, which has no guard, and are committed, so call fresh() before each test that uses the marts.
 */
final class WarehouseMarts
{
    public const CONTRACT = 'data-pipeline/dbt/cdp/models/marts/_cdp__models.yml';

    public const FIXTURES = 'warehouse_fixtures';

    private const SCHEMA = 'cdp';

    private static bool $created = false;

    private static bool $pipelineMigrated = false;

    /**
     * Point both connections at the test database, create the marts on first use in this process, and empty them.
     */
    public static function fresh(): void
    {
        self::connect();

        if (self::$created) {
            self::fixtures()->statement('truncate '.implode(', ', array_keys(self::contract())));

            return;
        }

        self::create();
    }

    /**
     * Before every test (tests/Pest.php): the warehouse is the test database, its marts and run queue created on first
     * use in this process but not emptied, so a page's top bar (its data status, read on every page) reads the tables
     * the CDP reads rather than failing on a warehouse the test never set up. A test that reads the marts calls fresh().
     */
    public static function ready(): void
    {
        self::connect();

        if (! self::$created) {
            self::create();
        }

        self::migratePipeline();
    }

    private static function connect(): void
    {
        $server = config('database.connections.'.config('database.default'));
        $warehouse = [
            ...config('database.connections.'.WarehouseDatabase::CONNECTION),
            ...array_intersect_key($server, array_flip(['host', 'port', 'username', 'password'])),
            'url' => null,
        ];
        config([
            'database.connections.'.WarehouseDatabase::CONNECTION => $warehouse,
            'database.connections.'.self::FIXTURES => $warehouse,
        ]);
        DB::purge(WarehouseDatabase::CONNECTION);
        DB::purge(self::FIXTURES);
    }

    private static function create(): void
    {
        self::fixtures()->statement('drop schema if exists '.self::SCHEMA.' cascade');
        self::fixtures()->statement('create schema '.self::SCHEMA);

        foreach (self::contract() as $table => $columns) {
            $definitions = collect($columns)->map(fn (array $column, string $name): string => sprintf(
                '"%s" %s%s', $name, $column['type'], $column['nullable'] ? '' : ' not null',
            ));
            self::fixtures()->statement("create table {$table} ({$definitions->implode(', ')})");
        }

        self::$created = true;
    }

    /**
     * Each mart's columns, in order, as dbt's enforced contract declares them.
     *
     * @return array<string, array<string, array{type: string, nullable: bool}>>
     */
    public static function contract(): array
    {
        $models = Yaml::parseFile(dirname(base_path(), 2).'/'.self::CONTRACT)['models'];

        return collect($models)->mapWithKeys(fn (array $model): array => [
            $model['name'] => collect($model['columns'])->mapWithKeys(fn (array $column): array => [
                $column['name'] => [
                    'type' => $column['data_type'],
                    'nullable' => ! collect($column['constraints'] ?? [])->contains('type', 'not_null'),
                ],
            ])->all(),
        ])->all();
    }

    /**
     * A Member's profile row, with the facts of a Member who joined and never visited unless given.
     *
     * @param  array<string, mixed>  $facts  `tenant_id` and any other column of cdp_member_profile
     * @return array<string, mixed> the row written
     */
    public static function profile(array $facts): array
    {
        return self::insert(MemberFacts::PROFILE, [
            'member_id' => (string) Str::uuid(),
            'joined_on' => '2025-01-01',
            'join_source' => 'pos',
            'consent_sms' => false,
            'consent_email' => false,
            'consent_whatsapp' => false,
            'consent_push' => false,
            'push_device' => false,
            'visits_total' => 0,
            'collected_total' => 0,
            'lifecycle_stage' => 'never_visited',
            'points_balance' => 0,
            'profile_complete' => false,
            'anonymised' => false,
            ...$facts,
        ]);
    }

    /**
     * A Member's Visits on one business date, one Visit at outlet OUT-1 unless given.
     *
     * @param  array<string, mixed>  $facts  `tenant_id`, `member_id`, `business_date` and any other column of cdp_member_daily
     * @return array<string, mixed> the row written
     */
    public static function daily(array $facts): array
    {
        return self::insert(MemberFacts::DAILY, [
            'outlet_id' => 'OUT-1',
            'channel' => 'pos',
            'order_type' => 'dine_in',
            'day_part' => 'lunch',
            'visits' => 1,
            'collected' => 1000,
            'gross_sales' => 1000,
            'voucher_visits' => 0,
            ...$facts,
        ]);
    }

    /**
     * A day a Member used the mobile app, or the mini program when `app` says so (HITL 14).
     *
     * @param  array<string, mixed>  $facts  `tenant_id`, `member_id`, `business_date` and `app` if not the mobile app
     */
    public static function appDay(array $facts): void
    {
        self::insert(MemberFacts::APP_DAYS, ['app' => 'mobile_app', ...$facts]);
    }

    /**
     * Members' orders in one hour of a day, at outlet OUT-1 unless given (A4).
     *
     * @param  array<string, mixed>  $facts  `tenant_id`, `business_date`, `hour`, `member_orders` and `outlet_id`
     */
    public static function ordersHour(array $facts): void
    {
        self::insert(OrderHabits::HOURLY, ['outlet_id' => 'OUT-1', ...$facts]);
    }

    /**
     * A Member's order, and the days since their order before it: null on their first, 0 on the same day (A4).
     *
     * @param  array<string, mixed>  $facts  `tenant_id`, `member_id`, `business_date` and `gap_days`; `pos_order_id` made up if not given
     */
    public static function orderGap(array $facts): void
    {
        self::insert(OrderHabits::ORDER_GAPS, ['pos_order_id' => (string) Str::uuid(), ...$facts]);
    }

    /**
     * A Member's order of these items, sold alone, at outlet OUT-1 unless given (A4).
     *
     * @param  list<string>  $items
     * @param  array<string, mixed>  $facts  `tenant_id`, `business_date` and any other column of cdp_order_items
     */
    public static function orderItems(string $orderId, array $items, array $facts): void
    {
        foreach ($items as $item) {
            self::insert(OrderHabits::ITEMS, ['pos_order_id' => $orderId, 'outlet_id' => 'OUT-1', 'item_id' => $item, 'combo_id' => null, ...$facts]);
        }
    }

    /**
     * @param  array<string, mixed>  $facts  `tenant_id`, `member_id`, `business_date` and any other column of cdp_member_points_daily
     * @return array<string, mixed> the row written
     */
    public static function pointsDaily(array $facts): array
    {
        return self::insert(MemberFacts::POINTS_DAILY, ['points_earned' => 0, 'points_redeemed' => 0, 'points_expired' => 0, 'points_adjusted' => 0, ...$facts]);
    }

    /**
     * @param  array<string, mixed>  $facts  `tenant_id`, `member_id`, `expires_on` and `points`
     * @return array<string, mixed> the row written
     */
    public static function pointsExpiring(array $facts): array
    {
        return self::insert(MemberFacts::POINTS_EXPIRING, $facts);
    }

    /**
     * One Campaign's or Automation run's results (slice 11): no orders and no cost unless given, and no Food Cost %.
     *
     * @param  array<string, mixed>  $facts  `tenant_id`, `campaign_id` and `broadcast_id` or `automation_id` and `automation_run_id`, and any other column of cdp_campaign_results
     * @return array<string, mixed> the row written
     */
    public static function campaignResult(array $facts): array
    {
        return self::insert(CampaignResults::MART, [
            'sent_on' => '2026-10-20',
            'vouchers_issued' => 0,
            'orders' => 0,
            'sales' => 0,
            'voucher_discount' => 0,
            'food_cost' => null,
            'gross_profit' => null,
            'messaging_cost' => 0,
            'push_sent' => 0,
            'food_cost_percent' => null,
            'offer' => null,
            'members_reached' => 0,
            'already_complete' => 0,
            'completed' => 0,
            'points_given' => 0,
            ...$facts,
        ]);
    }

    /**
     * A Member a Campaign messaged (K3), by SMS on 20 Oct 2026 unless given, who neither ordered, used its Voucher nor
     * opted out.
     *
     * @param  array<string, mixed>  $facts  `tenant_id`, `campaign_id` or `automation_id`, `member_id`, `broadcast_id`, and any other column of cdp_campaign_members
     */
    public static function campaignMember(array $facts): void
    {
        self::insert(CampaignFigures::MEMBERS, [
            'campaign_id' => null, 'automation_id' => null, 'channel' => 'sms', 'messaged_on' => '2026-10-20',
            'ordered_after' => isset($facts['first_ordered_on']), 'first_ordered_on' => null, 'used_voucher' => false, 'opted_out' => false,
            ...$facts,
        ]);
    }

    /**
     * A Visit of a Member a Campaign reached (K6b), who joined on 1 Jan 2026 and was messaged on 20 Oct 2026, unless
     * given; not credited to it, for RM 20.
     *
     * @param  array<string, mixed>  $facts  `tenant_id`, `campaign_id`, `member_id`, `business_date`, and any other column of cdp_campaign_member_visits
     */
    public static function campaignMemberVisit(array $facts): void
    {
        self::insert(GoalFigures::VISITS, [
            'campaign_id' => null, 'automation_id' => null, 'joined_on' => '2026-01-01', 'messaged_on' => '2026-10-20',
            'pos_order_id' => (string) Str::uuid(), 'collected' => 2000, 'credited' => false,
            ...$facts,
        ]);
    }

    /**
     * Deliveries of a send's messages on one day (K3), SMS sent on 20 Oct 2026 at no cost unless given.
     *
     * @param  array<string, mixed>  $facts  `tenant_id`, `campaign_id` or `automation_id`, `broadcast_id`, `deliveries`, and any other column of cdp_campaign_deliveries
     */
    public static function campaignDelivery(array $facts): void
    {
        self::insert(CampaignFigures::DELIVERIES, [
            'campaign_id' => null, 'automation_id' => null, 'automation_run_id' => null, 'day' => '2026-10-20',
            'channel' => 'sms', 'status' => 'sent', 'reason' => null, 'cost' => 0,
            ...$facts,
        ]);
    }

    /**
     * An order credited to a Campaign's send by its message (K3; ADR-045), on 21 Oct 2026, unless given.
     *
     * @param  array<string, mixed>  $facts  `tenant_id`, `campaign_id` or `automation_id`, `broadcast_id`, `pos_order_id`, and any other column of cdp_campaign_orders
     */
    public static function campaignOrder(array $facts): void
    {
        self::insert(CampaignFigures::ORDERS, [
            'campaign_id' => null, 'automation_id' => null, 'automation_run_id' => null, 'business_date' => '2026-10-21',
            'credited_by' => 'message', 'channel' => 'sms', 'used_voucher' => false,
            'gross' => 2000, 'voucher_discount' => 0, 'cash_voucher_paid' => 0, 'sales' => 2000, 'food_cost' => null,
            ...$facts,
        ]);
    }

    /**
     * The day of the Tenant's first POS Order, where its customer analytics start (slice 12, D12).
     */
    public static function firstOrder(int $tenantId, string $firstOrderOn): void
    {
        self::insert(LifecycleHistory::TENANT_HISTORY, ['tenant_id' => $tenantId, 'first_order_on' => $firstOrderOn]);
    }

    /**
     * Members in each stage at the end of each day, as `[date => [stage => members]]`: a stage left out has none.
     *
     * @param  array<string, array<string, int>>  $days
     */
    public static function lifecycleDaily(int $tenantId, array $days): void
    {
        foreach ($days as $date => $stages) {
            foreach (['active', 'lapsing', 'at_risk', 'dormant', 'never_visited'] as $stage) {
                self::insert(LifecycleHistory::DAILY, ['tenant_id' => $tenantId, 'business_date' => $date, 'stage' => $stage, 'members' => $stages[$stage] ?? 0]);
            }
        }
    }

    /**
     * The reachable Members at the end of each day, as `[date => [combination => members]]`, a combination its broadcast
     * channels joined by `+` in the mart's order (`sms+whatsapp`, `push`): a combination left out has none.
     *
     * @param  array<string, array<string, int>>  $days
     */
    public static function reachableDaily(int $tenantId, array $days): void
    {
        $combinations = ['sms', 'whatsapp', 'push', 'sms+whatsapp', 'sms+push', 'whatsapp+push', 'sms+whatsapp+push'];

        foreach ($days as $date => $reaches) {
            foreach ($combinations as $combination) {
                $channels = explode('+', $combination);
                self::insert(ReachHistory::DAILY, [
                    'tenant_id' => $tenantId,
                    'business_date' => $date,
                    ...array_combine(ReachHistory::CHANNELS, array_map(fn (string $channel): bool => in_array($channel, $channels, true), ReachHistory::CHANNELS)),
                    'members' => $reaches[$combination] ?? 0,
                ]);
            }
        }
    }

    /**
     * Members who entered a stage on a day, from another or (`from_stage` null) on joining.
     *
     * @param  array<string, mixed>  $facts  `tenant_id`, `business_date`, `from_stage`, `to_stage` and `members`
     */
    public static function stageMove(array $facts): void
    {
        self::insert(LifecycleHistory::MOVES, $facts);
    }

    /**
     * A Member's period in a Lifecycle Stage, `ended_on` null while it lasts.
     *
     * @param  array<string, mixed>  $facts  every column of cdp_member_stages
     */
    public static function stagePeriod(array $facts): void
    {
        self::insert(LifecycleHistory::STAGES, ['ended_on' => null, ...$facts]);
    }

    /**
     * A Member's span in a Lifecycle Stage between two Visits, before the stages merge them: `ended_on` null while it
     * lasts, and `visited_on`, the day visited it follows, null unless given (as never visited).
     *
     * @param  array<string, mixed>  $facts  every column of cdp_member_stage_spans
     */
    public static function stageSpan(array $facts): void
    {
        self::insert(LifecycleHistory::SPANS, ['ended_on' => null, 'visited_on' => null, ...$facts]);
    }

    /**
     * A Tenant's POS Orders not voided on a day, and of them the Members' orders; by default at one outlet, channel and
     * order type, with no Gross Sales.
     *
     * @param  array<string, mixed>  $facts  `outlet_id`, `channel`, `order_type`, `gross_sales`, `member_gross_sales`
     */
    public static function ordersDay(int $tenantId, string $date, int $orders, int $memberOrders, array $facts = []): void
    {
        self::insert(LifecycleHistory::ORDERS, [
            'tenant_id' => $tenantId, 'business_date' => $date, 'outlet_id' => 'OUT-1', 'channel' => 'pos', 'order_type' => 'dine_in',
            'orders' => $orders, 'member_orders' => $memberOrders, 'gross_sales' => 0, 'member_gross_sales' => 0, ...$facts,
        ]);
    }

    /**
     * @param  array<string, mixed>  $facts  `tenant_id`, `joined_month`, `months_after`, `members` and `visited`
     */
    public static function joinCohort(array $facts): void
    {
        self::insert(LifecycleHistory::COHORTS, $facts);
    }

    /**
     * One day of a Tenant's points (slice 12): nothing earned, spent, expired or adjusted unless given.
     *
     * @param  array<string, mixed>  $facts  `tenant_id`, `business_date`, `points_outstanding` and any other column of cdp_points_daily
     */
    public static function pointsDay(array $facts): void
    {
        self::insert(LoyaltyHistory::POINTS, ['points_earned' => 0, 'points_spent' => 0, 'points_expired' => 0, 'points_adjusted' => 0, ...$facts]);
    }

    /**
     * One day and Order Channel of a Tenant's points (CDP v1.1 gaps W10): nothing earned or spent unless given, on no
     * order (`channel` null) unless one is given.
     *
     * @param  array<string, mixed>  $facts  `tenant_id`, `business_date` and any other column of cdp_points_channels_daily
     */
    public static function pointsChannelDay(array $facts): void
    {
        self::insert(LoyaltyHistory::CHANNELS, ['channel' => null, 'points_earned' => 0, 'points_spent_cash' => 0, 'points_spent_voucher' => 0, 'cash_uses' => 0, ...$facts]);
    }

    /**
     * Members moving between tiers on a day (slice 12).
     *
     * @param  array<string, mixed>  $facts  `tenant_id`, `business_date`, `from_tier`, `to_tier`, `reason` and `members`
     */
    public static function tierMove(array $facts): void
    {
        self::insert(LoyaltyHistory::TIER_MOVES, $facts);
    }

    /**
     * A Member's span on a tier, `ended_on` null while it lasts.
     *
     * @param  array<string, mixed>  $facts  `tenant_id`, `member_id`, `tier`, `started_on` and `ended_on`
     */
    public static function tierSpan(array $facts): void
    {
        self::insert(LoyaltyHistory::TIER_SPANS, ['ended_on' => null, ...$facts]);
    }

    /**
     * The marts as built for this as-of date: `cdp_refresh` holds one row, as dbt builds it.
     */
    public static function refresh(string $asOfDate, string $builtAt = '2026-01-01 00:00:00+00'): void
    {
        self::fixtures()->table(FactsAsOf::REFRESH)->delete();
        self::insert(FactsAsOf::REFRESH, ['as_of_date' => $asOfDate, 'built_at' => $builtAt]);
    }

    /**
     * The warehouse's run queue, schema `pipeline`, made by the runner's own migrations (data-pipeline/runner/
     * migrations/), so Sync Now is tested against the table the runner keeps: migrated on first use in this process,
     * as the runner migrates (under its lock, each file once), then emptied. Call after fresh().
     */
    public static function pipeline(): void
    {
        self::migratePipeline();
        self::fixtures()->table('pipeline.runs')->delete();
    }

    private static function migratePipeline(): void
    {
        $connection = self::fixtures();

        if (! self::$pipelineMigrated) {
            $connection->transaction(function () use ($connection): void {
                $connection->select("select pg_advisory_xact_lock(hashtext('pipeline.migrate'))");
                $connection->statement('create schema if not exists pipeline');
                $connection->statement('create table if not exists pipeline.schema_migrations (version text primary key, applied_at timestamptz not null default now())');
                $applied = $connection->table('pipeline.schema_migrations')->pluck('version')->all();
                $files = glob(dirname(base_path(), 2).'/data-pipeline/runner/migrations/*.sql') ?: [];
                sort($files);

                foreach ($files as $file) {
                    $version = basename($file, '.sql');

                    if (! in_array($version, $applied, true)) {
                        $connection->unprepared((string) file_get_contents($file));
                        $connection->table('pipeline.schema_migrations')->insert(['version' => $version]);
                    }
                }
            });
            self::$pipelineMigrated = true;
        }
    }

    /**
     * A run in the queue, as the runner would have left it: claimed once it ran, settled with its finish time. Written
     * as the test database's superuser, which, unlike the CDP's login, may set every column.
     *
     * @param  array<string, mixed>  $attributes
     */
    public static function run(string $status, array $attributes = []): int
    {
        $settled = in_array($status, ['succeeded', 'failed'], true);

        return (int) self::fixtures()->table('pipeline.runs')->insertGetId([
            'product' => 'cdp',
            'kind' => 'build',
            'tenant_id' => null,
            'requested_by' => 'nightly',
            'status' => $status,
            'runner' => $status === 'queued' ? null : 'test-runner',
            'started_at' => $status === 'queued' ? null : now(),
            'heartbeat_at' => $status === 'queued' ? null : now(),
            'finished_at' => $settled ? now() : null,
            ...$attributes,
        ]);
    }

    /**
     * Changes a Member's profile row, as the next build would.
     *
     * @param  array<string, mixed>  $facts
     */
    public static function updateProfile(string $memberId, array $facts): void
    {
        self::fixtures()->table(MemberFacts::PROFILE)->where('member_id', $memberId)->update($facts);
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private static function insert(string $table, array $row): array
    {
        self::fixtures()->table($table)->insert($row);

        return $row;
    }

    private static function fixtures(): Connection
    {
        return DB::connection(self::FIXTURES);
    }
}
