<?php

namespace App\Catalog;

use Illuminate\Database\Eloquent\Model;

/**
 * A model whose rows are in the catalogue devices get: creating, changing or deleting one raises the catalogue
 * revision (CatalogRevision) of its outlet, or of every outlet of its Tenant. Only a write that changed something
 * raises it (`created`, `updated`, `deleted`; not a save with nothing dirty), and a model whose catalogue shows only
 * some of its fields says which changes count in changedCatalog().
 *
 * @mixin Model
 */
trait ChangesCatalog
{
    public static function bootChangesCatalog(): void
    {
        foreach (['created', 'updated', 'deleted'] as $event) {
            static::registerModelEvent($event, function (Model $model) use ($event): void {
                if ($event === 'updated' && ! $model->changedCatalog()) {
                    return;
                }

                $revision = app(CatalogRevision::class);
                $outletId = $model->catalogOutletId();

                $outletId === null
                    ? $revision->touchTenant((int) $model->getAttribute('tenant_id'))
                    : $revision->touchOutlet($outletId);
            });
        }
    }

    /** Whether the update just saved changed what the catalogue shows; any change by default. */
    public function changedCatalog(): bool
    {
        return true;
    }

    /** The outlet whose catalogue the row is in; null when it is in every outlet's of its Tenant. */
    public function catalogOutletId(): ?string
    {
        return null;
    }
}
