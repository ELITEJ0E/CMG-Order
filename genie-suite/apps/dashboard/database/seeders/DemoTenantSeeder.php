<?php

namespace Database\Seeders;

use App\Actions\DemoTenants\MakeDemoTenantUser;
use App\Models\User;
use App\Services\Warehouse\Placements;
use Genie\TenantGenerator\Core\Archetype\Archetype;
use Genie\TenantGenerator\Core\Registry\Registry;
use Genie\TenantGenerator\Core\Registry\RegistryEntry;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Makes each Demo Tenant the Registry (demo-tenants.yaml at the repo root) names signable-in to the dev Dashboard
 * (plan: docs/plans/tenant-generator): its Tenant, with its reserved ID and the Archetype's brand name, and one local
 * user, demo-<name>@genie.test, with the dev realm's password, so the same login works with GENIE_AUTH_MODE local and
 * sso (ProvisionSsoUser adopts a local user by its verified email). Its orders reach the Dashboard through the data
 * pipeline's genie source, not through here. MakeDemoTenantUser makes both, as it does for staging's demo-tenant:user.
 * Run on demand, never in production, and not from DatabaseSeeder:
 *
 *     php artisan db:seed --class=DemoTenantSeeder
 *
 * Running it again changes nothing: an existing Tenant and user are left as they are, the user's password included.
 */
class DemoTenantSeeder extends Seeder
{
    /** Every dev user's password in the dev realm (infra/keycloak/README.md), so one login works in both modes. */
    public const PASSWORD = 'password';

    public function __construct(
        private readonly Placements $placements,
        private readonly MakeDemoTenantUser $makeUser,
    ) {}

    /** Seeds every Demo Tenant the Registry names. */
    public function run(): void
    {
        self::refuseUnlessAvailable();

        foreach (Registry::find(base_path())->entries() as $entry) {
            $this->seedEntry($entry);
        }
    }

    /**
     * Seeds one Demo Tenant: its Tenant and its login's user, in one transaction. Returns the user.
     *
     * @throws RuntimeException in production, without the generator's core, for a Tenant ID below 9001, or when the
     *                          Dashboard holds the ID for another Tenant or the email for another Tenant's user (nothing
     *                          is changed then)
     */
    public function seedEntry(RegistryEntry $entry): User
    {
        self::refuseUnlessAvailable();

        $brand = Archetype::named($entry->archetype)->brandName();
        $user = $this->makeUser->handle($entry->tenantId, $brand, $entry->email(), self::PASSWORD);

        $this->report($entry, $brand);

        return $user;
    }

    /**
     * Refuses in production, and without the generator's core, a dev dependency that a production image leaves out.
     *
     * @throws RuntimeException
     */
    public static function refuseUnlessAvailable(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Demo Tenants are never seeded or checked in production.');
        }
        if (! class_exists(Registry::class)) {
            throw new RuntimeException('genie/tenant-generator-core is not installed. It is a dev dependency of apps/dashboard: run `composer install` there, with dev packages.');
        }
    }

    /**
     * Why the Dashboard can't read Tenant $tenantId's marts, or null when its file places it: the file is missing
     * from this checkout, or this process read the files before it was added.
     */
    public static function placementProblem(Placements $placements, RegistryEntry $entry): ?string
    {
        try {
            if ($placements->warehouseOf($entry->tenantId) !== null) {
                return null;
            }
            $reason = 'no file in data-pipeline/tenants/ places it';
        } catch (RuntimeException $e) {
            $reason = $e->getMessage();
        }

        return "The Dashboard can't read Tenant {$entry->tenantId}'s marts: {$reason}. Its file, data-pipeline/tenants/{$entry->slug()}.toml, must be in this checkout, and a Dashboard started before it was added needs a restart.";
    }

    private function report(RegistryEntry $entry, string $brand): void
    {
        $this->command?->info("{$brand} (Tenant {$entry->tenantId}) can sign in to the Dashboard.");
        $problem = self::placementProblem($this->placements, $entry);
        if ($problem !== null) {
            $this->command?->warn($problem);
        }
        $this->command?->line(implode("\n", [
            'Sign in at http://localhost:8000',
            "  email:    {$entry->email()}",
            '  password: '.self::PASSWORD,
            'Its orders reach the Dashboard through the data pipeline. Still to do, from the repo root:',
            "  bin/demo-tenant up {$entry->name}",
            "  (or by hand: a Sync of Tenant {$entry->tenantId}, then a batch build, through this checkout's runner)",
            "Then check it: php artisan demo-tenant:check {$entry->name}",
        ]));
    }
}
