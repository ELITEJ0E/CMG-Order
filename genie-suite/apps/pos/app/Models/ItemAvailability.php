<?php

namespace App\Models;

use App\Catalog\ChangesCatalog;
use App\Domain\Menu\Channel;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Whether an outlet sells an item on one of its own channels now: the 86 state. No row is available, so only items
 * someone switched off or back on have rows. Written only through set(), as the table has a composite key.
 *
 * @property int $tenant_id
 * @property string $outlet_id
 * @property string $item_id
 * @property Channel $channel
 * @property bool $available
 * @property string|null $changed_by the staff member who switched it at the till (B12a); null for the Back Office
 * @property Carbon $updated_at
 */
final class ItemAvailability extends Model
{
    use BelongsToTenant;
    use ChangesCatalog;

    public const CREATED_AT = null;

    public $incrementing = false;

    protected $table = 'item_availability';

    protected $primaryKey = null;

    protected function casts(): array
    {
        return ['tenant_id' => 'integer', 'channel' => Channel::class, 'available' => 'boolean'];
    }

    public function catalogOutletId(): ?string
    {
        return $this->outlet_id;
    }

    /**
     * Set the item's availability at the outlet on each channel given; other channels keep theirs. A channel whose
     * availability changes records who changed it: `$staffId` at the till, null for the Back Office.
     *
     * @param  array<string, bool>  $channels  by Channel value
     */
    public static function set(Outlet $outlet, Item $item, array $channels, ?string $staffId = null): void
    {
        foreach ($channels as $channel => $available) {
            $row = self::query()->where(['outlet_id' => $outlet->id, 'item_id' => $item->id, 'channel' => $channel])->first();

            if ($row === null) {
                $row = new self;
                $row->forceFill(['outlet_id' => $outlet->id, 'item_id' => $item->id, 'channel' => $channel]);
            } elseif ($row->available === $available) {
                continue;
            }

            $row->available = $available;
            $row->changed_by = $staffId;
            $row->save();
        }
    }

    /**
     * Each item's availability at the outlet on every channel, for the items that have rows.
     *
     * @return array<string, array<string, bool>> by item ID, then by Channel value
     */
    public static function at(Outlet $outlet): array
    {
        $byItem = [];

        foreach (self::query()->where('outlet_id', $outlet->id)->get() as $row) {
            $byItem[$row->item_id] ??= self::everywhere();
            $byItem[$row->item_id][$row->channel->value] = $row->available;
        }

        return $byItem;
    }

    /** @return array<string, bool> every channel, available */
    public static function everywhere(): array
    {
        return array_fill_keys(Channel::values(), true);
    }

    /**
     * The row's own key, for saving it: Eloquent knows no composite keys.
     *
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    protected function setKeysForSaveQuery($query): Builder
    {
        return $query->where([
            'outlet_id' => $this->getRawOriginal('outlet_id'),
            'item_id' => $this->getRawOriginal('item_id'),
            'channel' => $this->getRawOriginal('channel'),
        ]);
    }
}
