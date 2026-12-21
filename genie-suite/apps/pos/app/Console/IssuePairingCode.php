<?php

namespace App\Console;

use App\Devices\Pairing;
use App\Models\Outlet;
use App\Tenancy\CurrentTenant;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * A pairing code for a counter, as the admin API's POST /outlets/{outlet}/device-pairings gives, for pairing a
 * device in development without the Back Office. It never runs outside local and testing.
 */
#[Signature('pos:pairing-code {outlet : The outlet\'s code, e.g. MVM} {counter : The counter\'s number, e.g. 1} {--tenant=3 : The Tenant\'s ID}')]
#[Description('Print a one-time code that pairs a device to a counter')]
final class IssuePairingCode extends Command
{
    public function handle(Pairing $pairing): int
    {
        if (! app()->environment(['local', 'testing'])) {
            $this->components->error('pos:pairing-code runs only in the local and testing environments.');

            return self::FAILURE;
        }

        return CurrentTenant::run((int) $this->option('tenant'), function () use ($pairing): int {
            $outlet = Outlet::query()->where('code', $this->argument('outlet'))->where('active', true)->first();
            $counter = $outlet?->counters()->where('number', (int) $this->argument('counter'))->where('active', true)->first();

            if ($counter === null) {
                $this->components->error('No active counter '.$this->argument('counter').' at an active outlet '.$this->argument('outlet').' for Tenant '.$this->option('tenant').'.');

                return self::FAILURE;
            }

            $issued = $pairing->issue($counter);
            $this->components->info("Pairing code for {$outlet->name}, {$counter->name}: {$issued->code}");
            $this->line("It works once, until {$issued->expiresAt->toIso8601String()}.");

            return self::SUCCESS;
        });
    }
}
