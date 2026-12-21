<?php

namespace App\Models;

use App\Catalog\ChangesCatalog;
use App\Domain\Table\TableShape;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A table on an outlet's floor ("T3"), placed in an area on the floor plan's board (App\Domain\Table\FloorBoard).
 * Where guests sit; its live state (seated, billed) is B9's.
 *
 * @property string $id
 * @property int $tenant_id
 * @property string $outlet_id
 * @property string $area_id
 * @property string $name unique in the outlet
 * @property int $seats
 * @property TableShape $shape
 * @property int $x px from the board's left, on the 24 px grid
 * @property int $y px from the board's top, on the 24 px grid
 * @property int $rotation 0, or 90 for a long table stood up
 * @property int $sort
 * @property bool $active
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Area $area
 */
final class Table extends Model
{
    use BelongsToTenant;
    use ChangesCatalog;
    use HasUuids;

    /** The most seats at one table. */
    public const MAX_SEATS = 99;

    protected $table = 'tables';

    protected $fillable = ['area_id', 'name', 'seats', 'shape', 'x', 'y', 'rotation', 'sort', 'active'];

    protected $attributes = ['rotation' => 0, 'sort' => 0, 'active' => true];

    protected function casts(): array
    {
        return [
            'tenant_id' => 'integer',
            'seats' => 'integer',
            'shape' => TableShape::class,
            'x' => 'integer',
            'y' => 'integer',
            'rotation' => 'integer',
            'sort' => 'integer',
            'active' => 'boolean',
        ];
    }

    public function catalogOutletId(): ?string
    {
        return $this->outlet_id;
    }

    /** @return BelongsTo<Area, $this> */
    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class);
    }
}
