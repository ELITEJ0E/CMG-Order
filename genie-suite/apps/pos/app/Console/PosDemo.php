<?php

namespace App\Console;

use App\Catalog\CatalogImport;
use App\Catalog\CatalogRevision;
use App\Catalog\ItemImages;
use App\Domain\Staff\Pin;
use App\Domain\Staff\PinHash;
use App\Domain\Staff\Role;
use App\Models\Counter;
use App\Models\Outlet;
use App\Models\Staff;
use App\Tenancy\CurrentTenant;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * The prototype's outlet, counter and staff for Hungry House (Tenant 3), with documented dev PINs (README.md), so a
 * device can be paired and signed in to, and its catalogue (database/seeders/catalogs/hungry-house.json, through the
 * same import as POST /catalog/import) with its photos (database/seeders/catalogs/hungry-house-images, by item code);
 * with --banquet, the Banquet Hall floor preset too. Running it again puts back what it made: names, roles, outlets,
 * the dev PIN of anyone whose PIN was changed, every catalogue record the file lists, and its photos. It never runs
 * outside local and testing.
 */
#[Signature('pos:demo {--banquet : Also place the Banquet Hall preset, tables B1 to B32}')]
#[Description('Give Hungry House (Tenant 3) the prototype\'s outlet, counter, staff with dev PINs, and catalogue')]
final class PosDemo extends Command
{
    public const TENANT_ID = 3;

    public const OUTLET = ['code' => 'MVM', 'name' => 'Mid Valley Megamall'];

    public const COUNTER = ['number' => 1, 'name' => 'Counter 1'];

    /**
     * The prototype's staff (STAFF in its script); each dev PIN is the staff number twice.
     *
     * @var list<array{code: string, name: string, short_name: string, role: Role, pin: string}>
     */
    public const STAFF = [
        ['code' => 'HH-0142', 'name' => 'Aisyah Rahman', 'short_name' => 'Aisyah R.', 'role' => Role::Cashier, 'pin' => '142142'],
        ['code' => 'HH-0155', 'name' => 'Ken Tan', 'short_name' => 'Ken T.', 'role' => Role::KitchenCrew, 'pin' => '155155'],
        ['code' => 'HH-0161', 'name' => 'Priya Selvam', 'short_name' => 'Priya S.', 'role' => Role::Cashier, 'pin' => '161161'],
        ['code' => 'HH-0098', 'name' => 'Faizal Rahman', 'short_name' => 'Faizal R.', 'role' => Role::OutletManager, 'pin' => '098098'],
        ['code' => 'HH-0103', 'name' => 'Mei Ling Wong', 'short_name' => 'Mei L.', 'role' => Role::AssistantManager, 'pin' => '103103'],
        ['code' => 'HH-0120', 'name' => 'Hafiz Abdullah', 'short_name' => 'Hafiz A.', 'role' => Role::Cashier, 'pin' => '120120'],
    ];

    /** The catalogue files, in database/seeders/catalogs. */
    public const CATALOG = 'hungry-house.json';

    public const BANQUET = 'banquet-hall.json';

    /** The catalogue's photos, in database/seeders/catalogs, each named by its item's code. */
    public const IMAGES = 'hungry-house-images';

    public function handle(CatalogImport $import, ItemImages $images): int
    {
        if (! app()->environment(['local', 'testing'])) {
            $this->components->error('pos:demo runs only in the local and testing environments.');

            return self::FAILURE;
        }

        $files = $this->option('banquet') ? [self::CATALOG, self::BANQUET] : [self::CATALOG];

        [$results, $photos] = CurrentTenant::run(self::TENANT_ID, fn () => DB::transaction(function () use ($import, $images, $files): array {
            $outlet = Outlet::query()->firstOrNew(['code' => self::OUTLET['code']]);
            $outlet->fill(['name' => self::OUTLET['name']])->save();
            $outlet->activate();

            $counter = $outlet->counters()->firstOrNew(['number' => self::COUNTER['number']]);
            $counter->fill(['name' => self::COUNTER['name']])->save();
            $counter->activate();

            foreach (self::STAFF as $person) {
                $staff = Staff::query()->firstOrNew(['code' => $person['code']]);
                $staff->fill(['name' => $person['name'], 'short_name' => $person['short_name'], 'role' => $person['role']]);
                $staff->active = true;

                if (! $staff->exists || ! PinHash::check($person['pin'], $staff->pin_hash)) {
                    $staff->setPin(Pin::fromString($person['pin']));
                }

                $staff->save();
                $staff->outlets()->syncWithoutDetaching([$outlet->id => ['tenant_id' => self::TENANT_ID]]);
            }

            // The pivot write goes around the model events: the outlet's catalogue lists its staff.
            app(CatalogRevision::class)->touchTenant(self::TENANT_ID);

            return [
                array_map(fn (string $file): array => $import->import(self::catalog($file)), $files),
                $images->attachFolder(database_path('seeders/catalogs/'.self::IMAGES)),
            ];
        }));

        $this->components->info('Hungry House (Tenant 3): '.self::OUTLET['name'].' ('.self::OUTLET['code'].'), '.self::COUNTER['name'].', and its staff.');
        $this->table(['Code', 'Name', 'Role', 'Dev PIN'], array_map(
            fn (array $person): array => [$person['code'], $person['name'], $person['role']->label(), $person['pin']],
            self::STAFF,
        ));

        foreach ($files as $i => $file) {
            $this->components->twoColumnDetail($file, collect($results[$i])
                ->map(fn (array $outcome, string $section): string => $section.' '.(count($outcome['created']) + count($outcome['updated']) + count($outcome['unchanged'])))
                ->implode(', '));
        }

        AttachItemImages::report($this, $photos);

        return self::SUCCESS;
    }

    /**
     * A catalogue file in database/seeders/catalogs.
     *
     * @return array<string, mixed>
     */
    public static function catalog(string $file): array
    {
        return json_decode((string) file_get_contents(database_path('seeders/catalogs/'.$file)), true, flags: JSON_THROW_ON_ERROR);
    }
}
