<?php

use App\Tenancy\BelongsToTenant;
use App\Tenancy\CurrentTenant;
use App\Tenancy\TenantNotSet;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A Tenant-owned row, for these tests only: its table lives in the test's transaction.
 */
final class TenancyProbe extends Model
{
    use BelongsToTenant;

    public $timestamps = false;

    protected $guarded = [];
}

beforeEach(function () {
    Schema::create('tenancy_probes', function (Blueprint $table): void {
        $table->id();
        $table->bigInteger('tenant_id');
        $table->string('name');
    });
});

test('a query with no current Tenant fails instead of returning every Tenant\'s rows', function () {
    TenancyProbe::query()->create(['tenant_id' => 3, 'name' => 'Hungry House\'s']);

    TenancyProbe::query()->count();
})->throws(TenantNotSet::class);

test('a query returns only the current Tenant\'s rows', function () {
    TenancyProbe::query()->create(['tenant_id' => 3, 'name' => 'Hungry House\'s']);
    TenancyProbe::query()->create(['tenant_id' => 2, 'name' => 'Space Burger\'s']);

    expect(CurrentTenant::run(3, fn () => TenancyProbe::query()->pluck('name')->all()))->toBe(['Hungry House\'s']);
});

test('a row is created for the current Tenant, and never for another one', function () {
    $row = CurrentTenant::run(3, fn () => TenancyProbe::query()->create(['name' => 'Hungry House\'s']));
    expect($row->tenant_id)->toBe(3);

    expect(fn () => CurrentTenant::run(3, fn () => TenancyProbe::query()->create(['tenant_id' => 2, 'name' => 'Space Burger\'s'])))
        ->toThrow(LogicException::class, 'cannot be created for another Tenant');
});

test('a row needs a Tenant when none is current', function () {
    TenancyProbe::query()->create(['name' => 'Nobody\'s']);
})->throws(TenantNotSet::class);

test('run() restores the Tenant that was current before', function () {
    $tenant = app(CurrentTenant::class);
    $tenant->set(1);

    CurrentTenant::run(2, fn () => expect($tenant->id())->toBe(2));

    expect($tenant->id())->toBe(1);
});

test('the next request starts with no Tenant, as when Octane keeps the application between requests', function () {
    app(CurrentTenant::class)->set(1);

    app()->forgetScopedInstances();

    expect(app(CurrentTenant::class)->has())->toBeFalse();
});
