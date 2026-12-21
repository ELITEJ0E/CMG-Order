<?php

namespace App\Tenancy;

use App\Models\Tenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Scopes a model to the current Tenant. Every query is limited to its rows and fails with TenantNotSet when there
 * is no current Tenant; a new row takes the current Tenant's ID. A row may be created with an explicit `tenant_id`
 * when no Tenant is current (factories, seeders), but never for another Tenant than the current one.
 *
 * @mixin Model
 */
trait BelongsToTenant
{
    public static function bootBelongsToTenant(): void
    {
        static::addGlobalScope('tenant', function (Builder $query): void {
            $query->where($query->qualifyColumn('tenant_id'), app(CurrentTenant::class)->id());
        });

        static::creating(function (Model $model): void {
            $current = app(CurrentTenant::class);

            if (! $current->has()) {
                $model->getAttribute('tenant_id') ?? throw new TenantNotSet;

                return;
            }

            $model->setAttribute('tenant_id', $model->getAttribute('tenant_id') ?? $current->id());

            if ((int) $model->getAttribute('tenant_id') !== $current->id()) {
                throw new LogicException('A '.class_basename($model).' cannot be created for another Tenant than the current one.');
            }
        });
    }

    /**
     * @return BelongsTo<Tenant, $this>
     */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
