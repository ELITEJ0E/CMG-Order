<?php

namespace Database\Seeders;

use App\Customer\CustomerDatabase;
use App\Customer\Members\JoinSource;
use App\Customer\Members\MalaysianPhone;
use App\Customer\Members\Member;
use App\Customer\Orders\PaymentMethod;
use App\Customer\Orders\PosOrder;
use App\Customer\Orders\PosOrderLine;
use App\Customer\Orders\PosOrderPayment;
use App\Models\Tenant;
use App\Segments\SegmentMembership;
use App\Segments\SyncPrebuiltSegments;
use App\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Genie\TenantGenerator\Core\Format\GenieIds;
use Genie\TenantGenerator\Core\Format\InvalidDemoTenant;
use Genie\TenantGenerator\Core\Format\Reader;
use Genie\TenantGenerator\Core\Registry\Registry;
use Genie\TenantGenerator\Core\Registry\RegistryEntry;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Artisan;
use RuntimeException;

/**
 * Seeds a Demo Tenant the Registry (demo-tenants.yaml at the repo root) names, from the files tools/tenant-generator
 * generated into .demo-tenants/<name>/, for the CDP's Ordering Habits and All Members (plan: docs/plans/tenant-generator).
 * Its customers become POS Members, through the model, and its orders become POS Orders with their lines and payments,
 * bulk-inserted as MemberSeeder does: no points, tiers, Moments, consents or audits. Run on demand, never in production:
 *
 *     php artisan demo-tenant:seed <name>
 *
 * A Tenant with no Members and no orders gets every Member and every order in the files, whole days, today's included
 * when the files end today. A Tenant that has orders is extended instead: it gets the files' orders whose business day
 * is after its latest loaded one, for its Members, so after a new day (bin/demo-tenant up regenerates the files ending
 * today) it gets the new days, and on the same day nothing, so running it twice changes nothing. A Tenant with Members
 * but no orders is refused; demo-tenant:reset empties one. Rows get `updated_at` = now, so the warehouse's load, whose
 * cursor is `updated_at`, picks them up.
 */
class DemoTenantSeeder extends Seeder
{
    private const CHUNK = 500;

    /** A voided order was voided this long after it completed, as MemberSeeder has it. */
    private const VOIDED_AFTER_MINUTES = 20;

    /** Customer tables that refuse deletes and reference Members: a Demo writes none, so a row means real use. */
    private const APPEND_ONLY = ['point_entries', 'point_lot_spends', 'member_moments'];

    /** What a Demo Tenant writes in the customer database, in an order that deletes children first. */
    private const DEMO_TABLES = [
        'pos_order_payments', 'pos_order_lines', 'pos_orders',
        'member_rhythms', 'member_current_consents', 'member_consents', 'member_audits', 'member_addresses',
        'members', 'member_numbers',
    ];

    private CarbonImmutable $now;

    /**
     * Refuses: db:seed can't say which Demo, and seeding every one would make each depend on the others' files.
     *
     * @throws RuntimeException always
     */
    public function run(): void
    {
        throw new RuntimeException('Name the Demo Tenant to seed: php artisan demo-tenant:seed <name>');
    }

    /**
     * Seeds the Demo Tenant $entry names from its directory, or extends it, as seedTenant() does.
     *
     * @throws RuntimeException as seedTenant(), and when the directory is missing or was generated for other parameters
     */
    public function seedEntry(RegistryEntry $entry): bool
    {
        self::refuseUnlessAvailable();

        return $this->seedReader($this->openFor($entry), $entry->tenantId);
    }

    /**
     * Seeds the Demo Tenant in $directory as Tenant $tenantId, or extends it with the days after its latest loaded one
     * when it has orders: false, changing nothing, when there were no such days or the Tenant has Members but no orders.
     *
     * @throws RuntimeException in production, without the generator's core, for a Tenant ID below 9001, or for a
     *                          directory that does not hold a valid Demo Tenant
     */
    public function seedTenant(string $directory, int $tenantId): bool
    {
        self::refuseUnlessAvailable();

        try {
            $reader = Reader::open($directory);
            $reader->verify();
        } catch (InvalidDemoTenant $e) {
            throw new RuntimeException($e->summary($directory), previous: $e);
        }

        return $this->seedReader($reader, $tenantId);
    }

    /**
     * Deletes Tenant $tenantId's Members and POS Orders, with everything a Demo Tenant writes for them, and the
     * Segment memberships that named them. The Tenant and its Segments stay. Returns the rows deleted by table.
     *
     * @return array<string, int>
     *
     * @throws RuntimeException in production, for a Tenant ID below 9001, or when a table that refuses deletes
     *                          holds the Tenant's rows
     */
    public function resetTenant(int $tenantId): array
    {
        self::refuseUnlessAvailable();
        self::refuseRealTenant($tenantId);

        $db = CustomerDatabase::connection();
        $kept = array_values(array_filter(self::APPEND_ONLY, fn (string $table): bool => $db->table($table)->where('tenant_id', $tenantId)->exists()));
        if ($kept !== []) {
            throw new RuntimeException("Tenant {$tenantId} has rows in ".implode(', ', $kept).', which refuse deletes: its Members were used beyond the Demo, so it cannot be reset.');
        }

        try {
            $deleted = CustomerDatabase::transaction(fn (): array => array_combine(
                self::DEMO_TABLES,
                array_map(fn (string $table): int => $db->table($table)->where('tenant_id', $tenantId)->delete(), self::DEMO_TABLES),
            ));
        } catch (QueryException $e) {
            throw new RuntimeException("Tenant {$tenantId}'s Members are referenced by rows a Demo does not write, so nothing was deleted: {$e->getMessage()}", previous: $e);
        }

        return $deleted + ['segment_memberships' => CurrentTenant::run($tenantId, fn (): int => SegmentMembership::query()->delete())];
    }

    /**
     * Refuses in production, and without the generator's core, a dev dependency that a production image leaves out.
     *
     * @throws RuntimeException
     */
    public static function refuseUnlessAvailable(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Demo Tenants are never seeded or reset in production.');
        }
        if (! class_exists(Reader::class)) {
            throw new RuntimeException('genie/tenant-generator-core is not installed. It is a dev dependency of apps/cdp: run `composer install` there, with dev packages.');
        }
    }

    private static function refuseRealTenant(int $tenantId): void
    {
        if ($tenantId < Registry::FIRST_TENANT_ID) {
            throw new RuntimeException("Tenant {$tenantId} is not a Demo Tenant: their IDs start at ".Registry::FIRST_TENANT_ID.'.');
        }
    }

    /** The entry's directory, verified, generated as the entry says; otherwise a message with the command that generates it. */
    private function openFor(RegistryEntry $entry): Reader
    {
        try {
            return $entry->open();
        } catch (InvalidDemoTenant $e) {
            throw new RuntimeException($e->getMessage(), previous: $e);
        }
    }

    private function seedReader(Reader $reader, int $tenantId): bool
    {
        self::refuseRealTenant($tenantId);
        $this->now = CarbonImmutable::now();
        $manifest = $reader->manifest();

        $tenant = Tenant::query()->find($tenantId);
        if ($tenant === null) {
            $tenant = tap((new Tenant)->forceFill(['id' => $tenantId, 'name' => $manifest->brandName()]))->save();
            // Genie's Prebuilt Segments, which a Tenant otherwise gets at its first sign-in (slice 8b).
            SyncPrebuiltSegments::forTenant($tenantId);
        }

        $db = CustomerDatabase::connection();
        $latestDay = $db->table('pos_orders')->where('tenant_id', $tenantId)->max('business_date');
        if ($latestDay !== null) {
            return $this->extend($reader, $tenant, $tenantId, (string) $latestDay);
        }
        if ($db->table('members')->where('tenant_id', $tenantId)->exists()) {
            $this->command?->warn("{$tenant->name} (Tenant {$tenantId}) already has Members but no orders. Nothing was seeded: empty it first with `php artisan demo-tenant:reset <name>`.");

            return false;
        }

        [$members, $orders] = CurrentTenant::run($tenantId, fn (): array => CustomerDatabase::transaction(function () use ($reader, $tenantId): array {
            $members = $this->signUp($reader);
            $orders = $this->insertOrders($reader, $tenantId, $members, null);

            return [count($members), $orders];
        }));

        Artisan::call('rhythms:rebuild', ['--tenant' => $tenantId]);

        $this->command?->info("Seeded {$members} Members and {$orders} orders for {$tenant->name} (Tenant {$tenantId}), {$manifest->periodFrom()} to {$manifest->periodTo()}, and rebuilt their rhythms.");
        $this->command?->line(implode("\n", [
            'Still to do: bin/demo-tenant up <name>, from the repo root, which builds the CDP warehouse and checks it.',
            '  Or by hand, from data-pipeline/: uv run python -m runner request cdp build --wait',
            '  (or, with no runner serving: uv run python -m sync.cdp)',
            "Sign in through Keycloak as demo-<name>@genie.test with the dev password: the dev realm's login for Tenant {$tenantId}",
            '  (infra/keycloak/README.md says how a realm made before it was added gets it).',
        ]));

        return true;
    }

    /**
     * Adds to a Tenant that has orders the files' orders whose business day is after $latestDay, its latest loaded one,
     * with their lines and payments, for its Members, then rebuilds its rhythms if it added any.
     *
     * @throws RuntimeException when one of the Demo's customers is not one of the Tenant's Members
     */
    private function extend(Reader $reader, Tenant $tenant, int $tenantId, string $latestDay): bool
    {
        $added = CurrentTenant::run($tenantId, fn (): int => CustomerDatabase::transaction(
            fn (): int => $this->insertOrders($reader, $tenantId, $this->membersOf($reader, $tenantId), $latestDay),
        ));
        if ($added === 0) {
            $this->command?->info("{$tenant->name} (Tenant {$tenantId}) already holds the files' days through {$latestDay}. Nothing was added.");

            return false;
        }

        Artisan::call('rhythms:rebuild', ['--tenant' => $tenantId]);
        $this->command?->info("Extended {$tenant->name} (Tenant {$tenantId}) with {$added} orders, the files' days after {$latestDay} through {$reader->manifest()->periodTo()}, and rebuilt their rhythms.");

        return true;
    }

    /**
     * Each customer, signed up at a POS at the outlet of their first order (or the first outlet), on the day they
     * joined at noon in Malaysia.
     *
     * @return array<string, string> Member IDs by customer_ref
     */
    private function signUp(Reader $reader): array
    {
        $outlets = $this->outletIds($reader);
        $firstOrders = [];
        foreach ($reader->orders() as $order) {
            $ref = $order['customer_ref'];
            if ($ref === null) {
                continue;
            }
            $at = CarbonImmutable::parse($order['completed_at'])->getTimestamp();
            if (! isset($firstOrders[$ref]) || $at < $firstOrders[$ref]['at']) {
                $firstOrders[$ref] = ['at' => $at, 'outlet_id' => $outlets[$order['outlet_ref']]];
            }
        }

        $members = [];
        foreach ($reader->customers() as $customer) {
            $phone = MalaysianPhone::mobile($customer['phone'])
                ?? throw new RuntimeException("{$customer['customer_ref']}'s phone {$customer['phone']} is not a Malaysian mobile.");
            $words = explode(' ', trim($customer['name']));
            $lastName = count($words) > 1 ? array_pop($words) : null;

            $member = new Member([
                'phone' => $phone,
                'first_name' => implode(' ', $words),
                'last_name' => $lastName,
                'email' => $customer['email'],
                'birthday' => $customer['date_of_birth'],
            ]);
            $member->forceFill([
                'join_source' => JoinSource::Pos,
                'joined_outlet_id' => $firstOrders[$customer['customer_ref']]['outlet_id'] ?? reset($outlets),
                'created_at' => CarbonImmutable::parse("{$customer['joined_on']} 12:00", 'Asia/Kuala_Lumpur')->utc(),
                'updated_at' => $this->now,
            ])->save();

            $members[$customer['customer_ref']] = $member->id;
        }

        return $members;
    }

    /**
     * The Tenant's Members by the Demo's customer_ref, matched on their phone, as signUp() made them.
     *
     * @return array<string, string> Member IDs by customer_ref
     */
    private function membersOf(Reader $reader, int $tenantId): array
    {
        $ids = CustomerDatabase::connection()->table('members')->where('tenant_id', $tenantId)->whereNotNull('phone')->pluck('id', 'phone');
        $members = [];
        foreach ($reader->customers() as $customer) {
            $members[$customer['customer_ref']] = $ids[MalaysianPhone::mobile($customer['phone']) ?? ''] ?? throw new RuntimeException(
                "{$customer['customer_ref']} ({$customer['phone']}) is not one of Tenant {$tenantId}'s Members, so its orders cannot be added. Reset the Demo: bin/demo-tenant reset <name>, then up.",
            );
        }

        return $members;
    }

    /**
     * The orders whose business day is after $afterDate (null: every order), then their lines, then their payments,
     * bulk-inserted in chunks: the seeder's load, and its extension. All the orders go first: inserting each
     * chunk of orders with its lines took 70 s rather than 6 s for the kopitiam's 182 days on a new Tenant, nearly all
     * of it in the lines' foreign key checks (probably a plan for those made while pos_orders was nearly empty).
     *
     * @param  array<string, string>  $members  Member IDs by customer_ref
     * @return int the orders inserted
     */
    private function insertOrders(Reader $reader, int $tenantId, array $members, ?string $afterDate): int
    {
        $orders = static function () use ($reader, $afterDate): \Generator {
            foreach ($reader->orders() as $order) {
                if ($afterDate === null || $order['business_date'] > $afterDate) {
                    yield $order;
                }
            }
        };

        $count = $this->insertChunks(PosOrder::query(), $this->orderRows($reader, $orders(), $tenantId, $members));
        $this->insertChunks(PosOrderLine::query(), $this->lineRows($reader, $orders(), $tenantId));
        $this->insertChunks(PosOrderPayment::query(), $this->paymentRows($orders(), $tenantId));

        return $count;
    }

    /**
     * @param  iterable<array<string, mixed>>  $orders
     * @param  array<string, string>  $members  Member IDs by customer_ref
     * @return \Generator<int, array<string, mixed>>
     */
    private function orderRows(Reader $reader, iterable $orders, int $tenantId, array $members): \Generator
    {
        $outlets = $this->outletIds($reader);
        foreach ($orders as $order) {
            $voided = $order['status'] === 'voided';
            $totals = $order['totals'];

            yield [
                'tenant_id' => $tenantId,
                'pos_order_id' => GenieIds::posOrderId($order['order_ref']),
                'member_id' => $order['customer_ref'] === null ? null : $members[$order['customer_ref']],
                'order_version' => self::version($order),
                'outlet_id' => $outlets[$order['outlet_ref']],
                'business_date' => $order['business_date'],
                'completed_at' => $order['completed_at'],
                'channel' => $order['channel'],
                'order_type' => $order['order_type'],
                'items' => array_sum(array_column($order['lines'], 'quantity')),
                'gross' => $totals['gross'],
                'promotion_discount' => $totals['discount'],
                'voucher_discount' => 0,
                'service_charge' => $totals['service_charge'],
                'tax' => $totals['tax'],
                'collected' => $totals['collected'],
                'currency' => $totals['currency'],
                'captured_offline' => false,
                'voided_at' => $voided ? CarbonImmutable::parse($order['completed_at'])->addMinutes(self::VOIDED_AFTER_MINUTES)->toIso8601String() : null,
                'created_at' => $order['completed_at'],
                'updated_at' => $this->now->toIso8601String(),
            ];
        }
    }

    /**
     * @param  iterable<array<string, mixed>>  $orders
     * @return \Generator<int, array<string, mixed>>
     */
    private function lineRows(Reader $reader, iterable $orders, int $tenantId): \Generator
    {
        $categories = [];
        foreach ($reader->menuItems() as $item) {
            $categories[$item['item_ref']] = GenieIds::categoryId($item['category']['category_ref']);
        }

        foreach ($orders as $order) {
            foreach ($order['lines'] as $index => $line) {
                yield [
                    'tenant_id' => $tenantId,
                    'pos_order_id' => GenieIds::posOrderId($order['order_ref']),
                    // The order's own version: the warehouse joins lines to their order on it.
                    'order_version' => self::version($order),
                    'position' => $index + 1,
                    'line_id' => $line['line_ref'],
                    'item_id' => GenieIds::itemId($line['item_ref']),
                    'category_id' => $categories[$line['item_ref']] ?? null,
                    'combo_id' => null,
                    'qty' => $line['quantity'],
                    'unit_price' => $line['unit_price'],
                    'promotion_discount' => $line['discount'],
                    'voucher_discount' => 0,
                    'net' => $line['net'],
                ];
            }
        }
    }

    /**
     * @param  iterable<array<string, mixed>>  $orders
     * @return \Generator<int, array<string, mixed>>
     */
    private function paymentRows(iterable $orders, int $tenantId): \Generator
    {
        foreach ($orders as $order) {
            foreach ($order['payments'] as $index => $payment) {
                yield [
                    'tenant_id' => $tenantId,
                    'pos_order_id' => GenieIds::posOrderId($order['order_ref']),
                    'order_version' => self::version($order),
                    'position' => $index + 1,
                    'method' => PaymentMethod::from($payment['method'])->value,
                    'provider' => null,
                    'amount' => $payment['amount'],
                ];
            }
        }
    }

    /**
     * @param  \Generator<int, array<string, mixed>>  $rows
     * @return int the rows inserted
     */
    private function insertChunks(Builder $query, \Generator $rows): int
    {
        $count = 0;
        $chunk = [];
        foreach ($rows as $row) {
            $chunk[] = $row;
            if (count($chunk) === self::CHUNK) {
                $query->clone()->insert($chunk);
                $count += count($chunk);
                $chunk = [];
            }
        }
        if ($chunk !== []) {
            $query->clone()->insert($chunk);
            $count += count($chunk);
        }

        return $count;
    }

    /**
     * A voided order is a newer version of the completed one, as POS sends a void.
     *
     * @param  array<string, mixed>  $order
     */
    private static function version(array $order): int
    {
        return $order['status'] === 'voided' ? 2 : 1;
    }

    /**
     * Each outlet's ID as the CDP shows it, its name upper-kebab (`KOPI-LANE-BANGSAR`, GenieIds), since no producer
     * sends the CDP outlet names yet (OrderNames).
     *
     * @return array<string, string> by outlet_ref, in file order
     */
    private function outletIds(Reader $reader): array
    {
        $ids = [];
        foreach ($reader->outlets() as $outlet) {
            $ids[$outlet['outlet_ref']] = GenieIds::outletId($outlet['name']);
        }
        if (count(array_unique($ids)) !== count($ids)) {
            throw new RuntimeException('Two outlets have the same name, so their IDs would clash: '.implode(', ', $ids));
        }

        return $ids;
    }
}
