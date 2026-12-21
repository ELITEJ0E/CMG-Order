<?php

namespace App\Warehouse;

use Carbon\CarbonImmutable;

/**
 * The date the warehouse's facts are as of (the last Closed Day), and when dbt built them, from `cdp_refresh`. It is
 * the same for every Tenant: the marts are built for all of them at once.
 */
final readonly class FactsAsOf
{
    public const REFRESH = 'cdp_refresh';

    public function __construct(
        public CarbonImmutable $date,
        public CarbonImmutable $builtAt,
    ) {}

    /**
     * The latest build, or null when the marts have been created but never filled.
     */
    public static function latest(): ?self
    {
        $refresh = WarehouseDatabase::connection()->table(self::REFRESH)->first(['as_of_date', 'built_at']);

        return $refresh === null ? null : new self(
            CarbonImmutable::createFromFormat('!Y-m-d', $refresh->as_of_date),
            CarbonImmutable::parse($refresh->built_at),
        );
    }
}
