<?php

use App\Console\PosDemo;
use App\Domain\Staff\Pin;
use App\Domain\Staff\PinHash;
use App\Domain\Staff\Role;
use App\Models\Area;
use App\Models\Category;
use App\Models\Counter;
use App\Models\DevicePairing;
use App\Models\Discount;
use App\Models\Item;
use App\Models\ModifierGroup;
use App\Models\Outlet;
use App\Models\OutletSettings;
use App\Models\Reason;
use App\Models\Staff;
use App\Models\Table;
use App\Tenancy\CurrentTenant;
use Genie\Auth\Testing\FakeOrganizations;

/*
 * pos:demo gives Hungry House the prototype's outlet, counter, staff and catalogue; pos:pairing-code pairs a device to
 * it in development.
 */

test('pos:demo gives Hungry House the prototype\'s outlet, counter and staff, with their dev PINs', function () {
    $this->artisan('pos:demo')->assertSuccessful();

    CurrentTenant::run(3, function () {
        $outlet = Outlet::query()->sole();
        expect($outlet->only('code', 'name', 'timezone', 'active'))->toBe(['code' => 'MVM', 'name' => 'Mid Valley Megamall', 'timezone' => 'Asia/Kuala_Lumpur', 'active' => true])
            ->and(Counter::query()->sole()->only('outlet_id', 'number', 'name'))->toBe(['outlet_id' => $outlet->id, 'number' => 1, 'name' => 'Counter 1']);

        $staff = Staff::query()->with('outlets')->orderBy('code')->get();
        expect($staff->pluck('code')->all())->toBe(['HH-0098', 'HH-0103', 'HH-0120', 'HH-0142', 'HH-0155', 'HH-0161'])
            ->and($staff->firstWhere('code', 'HH-0098')->role)->toBe(Role::OutletManager);

        foreach (PosDemo::STAFF as $person) {
            $member = $staff->firstWhere('code', $person['code']);
            expect(PinHash::check($person['pin'], $member->pin_hash))->toBeTrue()
                ->and($member->outlets->pluck('id')->all())->toBe([$outlet->id]);
        }
    });
});

test('pos:demo imports the Hungry House catalogue, and with --banquet the Banquet Hall floor too', function () {
    $this->artisan('pos:demo')->expectsOutputToContain('hungry-house.json')->assertSuccessful();

    $counts = fn () => CurrentTenant::run(3, fn () => [
        'categories' => Category::query()->count(),
        'items' => Item::query()->count(),
        'modifier_groups' => ModifierGroup::query()->count(),
        'discounts' => Discount::query()->count(),
        'reasons' => Reason::query()->count(),
        'areas' => Area::query()->pluck('name')->all(),
        'tables' => Table::query()->count(),
    ]);

    expect($counts())->toBe(['categories' => 11, 'items' => 65, 'modifier_groups' => 23, 'discounts' => 5, 'reasons' => 37, 'areas' => ['Main Hall', 'Outdoor', 'Private Room'], 'tables' => 18])
        ->and(CurrentTenant::run(3, fn () => OutletSettings::of(Outlet::query()->sole())->only('service_charge_bp', 'tax_bp')))->toBe(['service_charge_bp' => 1000, 'tax_bp' => 600]);

    $this->artisan('pos:demo', ['--banquet' => true])->expectsOutputToContain('banquet-hall.json')->assertSuccessful();

    expect($counts())->toMatchArray(['items' => 65, 'areas' => ['Main Hall', 'Outdoor', 'Private Room', 'Banquet Hall'], 'tables' => 50])
        ->and(CurrentTenant::run(3, fn () => Table::query()->where('name', 'B32')->sole()->only('shape', 'seats', 'x', 'y')))->toMatchArray(['seats' => 2, 'x' => 1392, 'y' => 696]);
});

test('pos:demo run again puts back what it made, and keeps what it did not make', function () {
    $this->artisan('pos:demo')->assertSuccessful();

    $before = CurrentTenant::run(3, function () {
        $aisyah = Staff::query()->where('code', 'HH-0142')->sole();
        $faizal = Staff::query()->where('code', 'HH-0098')->sole();
        $aisyah->forceFill(['name' => 'Changed', 'role' => Role::OutletManager, 'active' => false])->setPin(Pin::fromString('271828'));
        $aisyah->save();
        Outlet::query()->sole()->deactivate();
        $klcc = Outlet::query()->forceCreate(['code' => 'KLCC', 'name' => 'Suria KLCC']);
        $faizal->outlets()->attach($klcc->id, ['tenant_id' => 3]);

        return ['faizal_hash' => $faizal->pin_hash];
    });

    $this->artisan('pos:demo')->assertSuccessful();

    CurrentTenant::run(3, function () use ($before) {
        $aisyah = Staff::query()->where('code', 'HH-0142')->sole();
        $faizal = Staff::query()->with('outlets')->where('code', 'HH-0098')->sole();

        expect($aisyah->only('name', 'role', 'active'))->toBe(['name' => 'Aisyah Rahman', 'role' => Role::Cashier, 'active' => true])
            ->and(PinHash::check('142142', $aisyah->pin_hash))->toBeTrue()
            ->and($faizal->pin_hash)->toBe($before['faizal_hash'])
            ->and($faizal->outlets)->toHaveCount(2)
            ->and(Outlet::query()->where('code', 'MVM')->sole()->active)->toBeTrue()
            ->and(Counter::query()->sole()->active)->toBeTrue()
            ->and(Staff::query()->count())->toBe(6)
            ->and(Outlet::query()->count())->toBe(2);
    });
});

test('pos:demo and pos:pairing-code never run outside local and testing', function (string $command, array $arguments) {
    app()->detectEnvironment(fn () => 'production');

    $this->artisan($command, $arguments)->assertFailed();

    expect(Outlet::query()->withoutGlobalScope('tenant')->count())->toBe(0);
})->with([
    'pos:demo' => ['pos:demo', []],
    'pos:pairing-code' => ['pos:pairing-code', ['outlet' => 'MVM', 'counter' => 1]],
]);

test('pos:pairing-code prints a code that pairs a device to the counter', function () {
    fakeBackOffice([FakeOrganizations::organization(3, 'Hungry House', ['pos'])]);
    $this->artisan('pos:demo')->assertSuccessful();

    $this->artisan('pos:pairing-code', ['outlet' => 'MVM', 'counter' => 1])
        ->expectsOutputToContain('Pairing code for Mid Valley Megamall, Counter 1')
        ->assertSuccessful();

    expect(CurrentTenant::run(3, fn () => DevicePairing::query()->count()))->toBe(1);
});

test('pos:pairing-code refuses a counter that is not there, or not active', function (array $arguments) {
    $this->artisan('pos:demo')->assertSuccessful();
    CurrentTenant::run(3, fn () => Outlet::query()->forceCreate(['code' => 'KLCC', 'name' => 'Suria KLCC', 'active' => false]));

    $this->artisan('pos:pairing-code', $arguments)->assertFailed();

    expect(DevicePairing::query()->withoutGlobalScope('tenant')->count())->toBe(0);
})->with([
    'no such counter' => [['outlet' => 'MVM', 'counter' => 2]],
    'no such outlet' => [['outlet' => 'PAV', 'counter' => 1]],
    'an inactive outlet' => [['outlet' => 'KLCC', 'counter' => 1]],
    'another Tenant' => [['outlet' => 'MVM', 'counter' => 1, '--tenant' => 4]],
]);
