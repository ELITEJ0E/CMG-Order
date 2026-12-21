<?php

namespace App\Warehouse;

use Illuminate\Database\Connection;
use Illuminate\Database\Events\ConnectionEstablished;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The warehouse, where dbt builds the CDP's marts (slice 8a). The CDP only reads it: every session on the connection
 * is made read-only, with a statement timeout, as soon as it is established, whatever its role allows. Its queries
 * go through MemberFacts, CampaignResults, LifecycleHistory and FactsAsOf.
 */
final class WarehouseDatabase
{
    public const CONNECTION = 'warehouse';

    /** A query slower than this is cancelled, so a rule that scans too much cannot hold up the warehouse. */
    public const STATEMENT_TIMEOUT = '5s';

    public static function connection(): Connection
    {
        return DB::connection(self::CONNECTION);
    }

    /**
     * A query on one mart limited to one Tenant: a subquery under the mart's own name, so no condition, `orWhere` or
     * join added to it can reach another Tenant's rows. The marts hold every Tenant and have no BelongsToTenant.
     */
    public static function forTenant(string $mart, int $tenantId): Builder
    {
        $connection = self::connection();

        return $connection->query()->fromSub($connection->table($mart)->where('tenant_id', $tenantId), $mart);
    }

    /**
     * Listens for ConnectionEstablished, which fires on every connect and reconnect.
     */
    public static function guardSession(ConnectionEstablished $event): void
    {
        if ($event->connectionName !== self::CONNECTION) {
            return;
        }

        $event->connection->statement('set session characteristics as transaction read only');
        $event->connection->statement("set statement_timeout = '".self::STATEMENT_TIMEOUT."'");
    }
}
