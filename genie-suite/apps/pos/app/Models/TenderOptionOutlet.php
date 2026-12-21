<?php

namespace App\Models;

use App\Catalog\ChangesCatalog;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Whether an outlet offers one of its Tenant's tender options (B4b): an outlet can narrow the Tenant's list, as the
 * Back Office's payment channels are narrowed per store. No row is offered, so only options someone switched have
 * rows. Written only through set(), as the table has a composite key.
 *
 * @property int $tenant_id
 * @property string $outlet_id
 * @property string $tender_option_id
 * @property bool $offered
 * @property Carbon $updated_at
 */
final class TenderOptionOutlet extends Model
{
    use BelongsToTenant;
    use ChangesCatalog;

    public const CREATED_AT = null;

    public $incrementing = false;

    protected $table = 'tender_option_outlets';

    protected $primaryKey = null;

    protected function casts(): array
    {
        return ['tenant_id' => 'integer', 'offered' => 'boolean'];
    }

    public function catalogOutletId(): ?string
    {
        return $this->outlet_id;
    }

    /** Switch the option on or off at the outlet; nothing is written when it is so already. */
    public static function set(Outlet $outlet, TenderOption $option, bool $offered): void
    {
        $row = self::query()->where(['outlet_id' => $outlet->id, 'tender_option_id' => $option->id])->first();

        if ($row === null) {
            if ($offered) {
                return;
            }
            $row = new self;
            $row->forceFill(['outlet_id' => $outlet->id, 'tender_option_id' => $option->id]);
        } elseif ($row->offered === $offered) {
            return;
        }

        $row->offered = $offered;
        $row->save();
    }

    /**
     * The options switched off at the outlet.
     *
     * @return array<string, true> by tender option ID
     */
    public static function offAt(string $outletId): array
    {
        return array_fill_keys(
            self::query()->where(['outlet_id' => $outletId, 'offered' => false])->pluck('tender_option_id')->all(),
            true,
        );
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
            'tender_option_id' => $this->getRawOriginal('tender_option_id'),
        ]);
    }
}
