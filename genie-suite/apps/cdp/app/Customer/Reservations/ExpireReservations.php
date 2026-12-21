<?php

namespace App\Customer\Reservations;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Lets go of reservations held past their expiry, for every Tenant, so what they held is free again. An order that
 * lists one when it is completed still confirms it, late (P3, R10).
 */
#[Signature('reservations:expire')]
#[Description('Expire reservations that were held past their expiry')]
final class ExpireReservations extends Command
{
    public function handle(): int
    {
        $expired = Reservation::query()->withoutGlobalScope('tenant')
            ->where('status', ReservationStatus::Held)
            ->where('expires_at', '<=', now())
            ->update(['status' => ReservationStatus::Expired, 'updated_at' => now()]);

        $this->components->info("Expired {$expired} ".str('reservation')->plural($expired).'.');

        return self::SUCCESS;
    }
}
