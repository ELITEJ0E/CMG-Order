<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;

/**
 * A staff user of one Tenant, created at their first sign-in. Keycloak owns their access and their profile
 * (ADR-047); the CDP refreshes its copy of the profile at each sign-in.
 *
 * @property int $id
 * @property string $idp_subject
 * @property int $tenant_id
 * @property string $name
 * @property string $email
 * @property-read Tenant $tenant
 */
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory;

    use InCdpDatabase;

    protected $hidden = ['remember_token'];

    /**
     * @return BelongsTo<Tenant, $this>
     */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
