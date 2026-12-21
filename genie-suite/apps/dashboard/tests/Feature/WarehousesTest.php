<?php

use App\Models\Core\DimOutlet;
use App\Models\Marts\DailySalesByOutlet;
use App\Models\Tenant;
use App\Services\Dashboard\DashboardFilters;
use App\Services\Dashboard\Mart\Mart;
use App\Services\Dashboard\Mart\MartScope;
use App\Services\Warehouse\Placements;
use App\Services\Warehouse\TenantFilePlacements;
use App\Services\Warehouse\TenantNotPlaced;
use App\Services\Warehouse\UnknownWarehouse;
use App\Services\Warehouse\WarehouseNotChosen;
use App\Services\Warehouse\Warehouses;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

/**
 * A second warehouse, silo_hh, on the test database too: a connection of its own, so a query shows which warehouse it
 * went to by its connection's name.
 */
function withSecondWarehouse(): void
{
    config([
        'database.warehouses' => ['pool_1', 'silo_hh'],
        'database.connections.warehouse_silo_hh' => config('database.connections.warehouse_pool_1'),
    ]);
}

/** The connection each warehouse query of `$read` ran on. */
function warehouseConnectionsOf(Closure $read): array
{
    $connections = [];
    DB::listen(function ($query) use (&$connections) {
        if (str_starts_with($query->connectionName, 'warehouse_')) {
            $connections[] = $query->connectionName;
        }
    });
    $read();

    return array_values(array_unique($connections));
}

it('reads a Tenant\'s warehouse from its placement', function () {
    placeTenant(3, 'pool_1');

    expect(app(Warehouses::class)->warehouseOf(3))->toBe('pool_1')
        // The connection config/database.php makes from WAREHOUSES and WAREHOUSE_POOL_1_*.
        ->and(config('database.connections.warehouse_pool_1.search_path'))->toBe('core,marts')
        ->and(app(Warehouses::class)->connectionFor(3))->toBe('warehouse_pool_1')
        ->and(DailySalesByOutlet::forTenant(3)->getConnection()->getName())->toBe('warehouse_pool_1');
});

it('sends each Tenant\'s queries to its own warehouse and no other', function () {
    withSecondWarehouse();
    placeTenant(3, 'silo_hh');
    placeTenant(1, 'pool_1');
    resetAnalyticsFixtures();
    seedDailySalesRows(3, [['business_date' => '2026-05-10', 'outlet_id' => 'outlet-a', 'net_sales' => 10]]);

    $hh = new DashboardFilters(tenantId: 3);
    $mk = new DashboardFilters(tenantId: 1);

    expect(warehouseConnectionsOf(fn () => app(MartScope::class)->apply(Mart::DailySales, $hh)->count()))
        ->toBe(['warehouse_silo_hh'])
        ->and(warehouseConnectionsOf(fn () => app(MartScope::class)->apply(Mart::DailySales, $mk)->count()))
        ->toBe(['warehouse_pool_1'])
        // The Tenant's rows only, in its warehouse.
        ->and(DailySalesByOutlet::forTenant(3)->toRawSql())->toContain('"tenant_id" = 3');
});

it('fails loudly for a Tenant with no placement, rather than guessing a warehouse', function () {
    placeTenant(404, null);

    expect(fn () => app(Warehouses::class)->connectionFor(404))
        ->toThrow(TenantNotPlaced::class, 'Tenant 404 has no placement')
        ->and(fn () => DimOutlet::forTenant(404)->get())->toThrow(TenantNotPlaced::class)
        ->and(fn () => app(MartScope::class)->apply(Mart::DailySales, new DashboardFilters(tenantId: 404)))
        ->toThrow(TenantNotPlaced::class);
});

it('reads each Tenant\'s warehouse from its file in the data pipeline\'s tenants/ folder', function () {
    $placements = new TenantFilePlacements(config('database.tenant_files'));

    expect(realpath(config('database.tenant_files')))->toBe(realpath(base_path('../../data-pipeline/tenants')))
        ->and($placements->warehouseOf(3))->toBe('pool_1')
        ->and($placements->warehouseOf(1))->toBe('pool_1')
        ->and($placements->warehouseOf(404))->toBeNull();
});

it('fails loudly on a Tenant\'s file it can\'t read a warehouse from', function () {
    $directory = sys_get_temp_dir().'/tenant-files-'.bin2hex(random_bytes(4));
    mkdir($directory);
    try {
        file_put_contents("{$directory}/hh.toml", "[tenant]\ntenant_id = 3\nwarehouse = \"silo_hh\"\n");
        expect((new TenantFilePlacements($directory))->warehouseOf(3))->toBe('silo_hh');

        file_put_contents("{$directory}/hh2.toml", "[tenant]\ntenant_id = 3\nwarehouse = \"pool_1\"\n");
        expect(fn () => (new TenantFilePlacements($directory))->warehouseOf(3))
            ->toThrow(RuntimeException::class, 'Tenant 3 has two files');

        file_put_contents("{$directory}/hh2.toml", "[tenant]\ntenant_id = 4\n");
        expect(fn () => (new TenantFilePlacements($directory))->warehouseOf(3))
            ->toThrow(RuntimeException::class, 'needs [tenant] with tenant_id (a number) and warehouse (a name)');

        expect(fn () => (new TenantFilePlacements("{$directory}/missing"))->warehouseOf(3))
            ->toThrow(RuntimeException::class, 'No Tenants\' files');
    } finally {
        array_map('unlink', glob("{$directory}/*.toml") ?: []);
        rmdir($directory);
    }
});

it('fails loudly for a warehouse this Dashboard has no connection for', function () {
    placeTenant(3, 'silo_hh');

    expect(fn () => app(Warehouses::class)->connectionFor(3))
        ->toThrow(UnknownWarehouse::class, "Warehouse 'silo_hh' is not one this Dashboard can reach (WAREHOUSES=pool_1)")
        ->and(fn () => DimOutlet::inWarehouse('silo_mk'))->toThrow(UnknownWarehouse::class);
});

it('refuses a warehouse query that names no Tenant or warehouse', function () {
    expect(fn () => DailySalesByOutlet::query()->count())->toThrow(WarehouseNotChosen::class, 'DailySalesByOutlet::forTenant')
        ->and(fn () => DimOutlet::query()->where('tenant_id', 3)->get())->toThrow(WarehouseNotChosen::class);
});

it('places every Tenant a test creates, as its file would place it', function () {
    $tenant = Tenant::factory()->create();

    expect(app(Placements::class)->warehouseOf($tenant->id))->toBe(TEST_WAREHOUSE);
});
