<?php

namespace App\Auth;

use App\Broadcasting\Whatsapp\ProvideTenantStarters;
use App\Models\Tenant;
use App\Models\User;
use App\Segments\SyncPrebuiltSegments;
use Genie\Auth\Contracts\ProvisionsUsers;
use Genie\Auth\Exceptions\InvalidIdentity;
use Genie\Auth\Identity;
use Illuminate\Support\Facades\DB;

/**
 * Creates or refreshes the CDP's copy of the signed-in user and their Tenant. Tenant IDs come from the Tenant's
 * Keycloak Organization (`tenant_id`, ADR-047), so a Tenant row takes the claimed ID. Users are found by Keycloak
 * subject only: the CDP never had local accounts, so there is nothing to link by email.
 */
final class ProvisionCdpUser implements ProvisionsUsers
{
    public function provision(Identity $identity): User
    {
        return DB::transaction(function () use ($identity): User {
            $tenant = Tenant::query()->find($identity->tenantId) ?? (new Tenant)->forceFill(['id' => $identity->tenantId]);
            $tenant->forceFill(['name' => $identity->tenantName])->save();

            // A Tenant new to the CDP starts with Genie's Prebuilt Segments (slice 8b, D7), and Beely's starter WhatsApp
            // templates, submitted to Meta once it has signed in (HITL 109).
            if ($tenant->wasRecentlyCreated) {
                SyncPrebuiltSegments::forTenant($tenant->id);
                ProvideTenantStarters::dispatch($tenant->id)->afterCommit();
            }

            $user = User::query()->where('idp_subject', $identity->subject)->first() ?? new User;

            if ($user->exists && $user->tenant_id !== $identity->tenantId) {
                throw new InvalidIdentity(__('This account already belongs to another Tenant in the Customer Data Platform.'));
            }

            $user->forceFill([
                'idp_subject' => $identity->subject,
                'tenant_id' => $identity->tenantId,
                'name' => $identity->name,
                'email' => $identity->email,
            ])->save();

            return $user;
        });
    }
}
