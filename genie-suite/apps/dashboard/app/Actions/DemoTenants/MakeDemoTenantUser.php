<?php

namespace App\Actions\DemoTenants;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use SensitiveParameter;

/**
 * Makes a Demo Tenant signable-in to the Dashboard (plan: docs/plans/tenant-generator): its Tenant, with its reserved
 * ID, and one local user. The one version of it, called by dev's DemoTenantSeeder and by staging's demo-tenant:user, so
 * it uses nothing of the generator's core, a dev dependency that staging's image leaves out.
 */
final class MakeDemoTenantUser
{
    /** Demo Tenants' IDs start here, clear of real Tenants' (the core's Registry::FIRST_TENANT_ID). */
    public const int FIRST_TENANT_ID = 9001;

    /**
     * Makes what is missing, in one transaction. A Tenant and a user that exist are left as they are, but for the
     * user's password when $setPassword.
     *
     * @throws RuntimeException in production, for a Tenant ID below 9001, or when the Dashboard holds the ID for
     *                          another Tenant or the email for another Tenant's user (nothing is changed then)
     */
    public function handle(int $tenantId, string $brand, string $email, #[SensitiveParameter] string $password, bool $setPassword = false): User
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Demo Tenants are never made in production.');
        }
        if ($tenantId < self::FIRST_TENANT_ID) {
            throw new RuntimeException("Tenant {$tenantId} is not a Demo Tenant: their IDs start at ".self::FIRST_TENANT_ID.'.');
        }

        return DB::transaction(function () use ($tenantId, $brand, $email, $password, $setPassword): User {
            $tenant = Tenant::query()->lockForUpdate()->find($tenantId);
            if ($tenant !== null && $tenant->tenant_name !== $brand) {
                throw new RuntimeException("Tenant {$tenantId} in the Dashboard is {$tenant->tenant_name}, not the Demo Tenant {$brand}. Nothing was changed: give the Demo another tenant_id in demo-tenants.yaml.");
            }
            if ($tenant === null) {
                // With its reserved ID, the sequence left alone, so real Tenants never get an ID in the Demo range.
                $tenant = (new Tenant)->forceFill(['id' => $tenantId, 'tenant_name' => $brand, 'tenant_status' => 'active']);
                $tenant->save();
            }

            $user = User::query()->where('email', $email)->first();
            if ($user !== null && (int) $user->tenant_id !== $tenantId) {
                throw new RuntimeException("{$email} is a user of Tenant {$user->tenant_id}, not of the Demo Tenant {$brand} (Tenant {$tenantId}). Nothing was changed.");
            }
            if ($user === null) {
                $user = (new User)->forceFill([
                    'tenant_id' => $tenantId,
                    'name' => "{$brand} Demo",
                    'email' => $email,
                    'password' => Hash::make($password),
                    'email_verified_at' => now(),
                ]);
                $user->save();
            } elseif ($setPassword && ! Hash::check($password, $user->password)) {
                $user->forceFill(['password' => Hash::make($password)])->save();
            }

            return $user;
        });
    }
}
