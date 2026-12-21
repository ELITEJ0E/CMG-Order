<?php

namespace App\Console;

use App\Catalog\ItemImages;
use App\Tenancy\CurrentTenant;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Gives a Tenant's items their photos from a folder of files named by item code (`BUR-001.jpg`), until the Back Office
 * publishes the menu with its photos (plan C2). Running it again changes only the photos that differ; a file naming no
 * item is listed and left out. One transaction: a file that is not a JPEG, PNG or WebP image under 2 MB attaches none.
 */
#[Signature('pos:item-images {folder : A folder of photos named by item code, e.g. BUR-001.jpg} {--tenant= : The Tenant\'s ID}')]
#[Description('Attach menu item photos from a folder, matched by item code')]
final class AttachItemImages extends Command
{
    public function handle(ItemImages $images): int
    {
        $tenant = filter_var($this->option('tenant'), FILTER_VALIDATE_INT);

        if ($tenant === false) {
            $this->components->error('Give the Tenant: --tenant=<ID>.');

            return self::FAILURE;
        }

        try {
            $outcome = CurrentTenant::run($tenant, fn (): array => DB::transaction(fn (): array => $images->attachFolder($this->argument('folder'))));
        } catch (InvalidArgumentException $failure) {
            $this->components->error($failure->getMessage().' No photo was attached.');

            return self::FAILURE;
        }

        self::report($this, $outcome);

        return self::SUCCESS;
    }

    /**
     * Prints what attachFolder() did.
     *
     * @param  array{attached: list<string>, unchanged: list<string>, unknown: list<string>}  $outcome
     */
    public static function report(Command $command, array $outcome): void
    {
        $command->components->twoColumnDetail('Photos', count($outcome['attached']).' attached, '.count($outcome['unchanged']).' unchanged');

        if ($outcome['unknown'] !== []) {
            $command->components->warn('No item has the code of: '.implode(', ', $outcome['unknown']));
        }
    }
}
