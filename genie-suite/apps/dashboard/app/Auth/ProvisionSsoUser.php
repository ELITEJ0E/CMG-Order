<?php

namespace App\Auth;

use App\Models\Tenant;
use App\Models\User;
use Genie\Auth\Contracts\ProvisionsUsers;
use Genie\Auth\Exceptions\InvalidIdentity;
use Genie\Auth\Identity;
use Illuminate\Support\Facades\DB;

/**
 * Creates or updates the Dashboard user for a sign-in through Genie's Keycloak.
 *
 * Tenant IDs and names come from the Tenant's Keycloak Organization (`tenant_id`, `tenant_name`, ADR-047), so the
 * local Tenant row is created with the claimed ID when this is the Tenant's first sign-in, and takes the
 * Organization's name on every sign-in.
 */
final class ProvisionSsoUser implements ProvisionsUsers
{
    public function provision(Identity $identity): User
    {
        return DB::transaction(function () use ($identity): User {
            $tenant = Tenant::query()->find($identity->tenantId);

            if ($tenant === null) {
                (new Tenant)->forceFill([
                    'id' => $identity->tenantId,
                    'tenant_name' => $identity->tenantName,
                    'tenant_status' => 'active',
                ])->save();
            } elseif ($identity->tenantName !== '' && $tenant->tenant_name !== $identity->tenantName) {
                $tenant->forceFill(['tenant_name' => $identity->tenantName])->save();
            }

            $user = $this->find($identity) ?? new User;

            if ($user->exists && $user->tenant_id !== $identity->tenantId) {
                throw new InvalidIdentity('This account already belongs to another Tenant in the Analytical Dashboard.');
            }

            $user->forceFill([
                'idp_subject' => $identity->subject,
                'tenant_id' => $identity->tenantId,
                'name' => $identity->name,
                'email' => $identity->email,
                'email_verified_at' => $identity->emailVerified ? ($user->email_verified_at ?? now()) : null,
            ])->save();

            return $user;
        });
    }

    /**
     * An existing local user is linked by email only when Keycloak has verified that email.
     */
    private function find(Identity $identity): ?User
    {
        $bySubject = User::query()->where('idp_subject', $identity->subject)->first();

        if ($bySubject !== null) {
            return $bySubject;
        }

        $byEmail = User::query()->where('email', $identity->email)->first();

        if ($byEmail === null) {
            return null;
        }

        if ($byEmail->idp_subject !== null) {
            throw new InvalidIdentity('This email is already linked to a different account.');
        }

        if (! $identity->emailVerified) {
            throw new InvalidIdentity('Verify your email address in your account before signing in.');
        }

        return $byEmail;
    }
}
