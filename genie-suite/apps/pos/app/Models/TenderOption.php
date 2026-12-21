<?php

namespace App\Models;

use App\Catalog\ChangesCatalog;
use App\Domain\Payment\Tender;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A card type or an e-wallet the till offers as a tile when a card or e-wallet payment is recorded (B4b), one of the
 * Tenant's, set by the Back Office. A payment stores its `code` as `provider` and its name as sold, so the code and
 * the tender are fixed once made: to replace one, deactivate it and add another. Never deleted. An outlet may switch
 * it off (TenderOptionOutlet).
 *
 * @property string $id
 * @property int $tenant_id
 * @property string $code lowercase snake case, unique in the Tenant across both tenders
 * @property Tender $tender card or ewallet
 * @property string $name a brand name, not translated
 * @property int $sort its place in its tender's list
 * @property bool $active
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
final class TenderOption extends Model
{
    use BelongsToTenant;
    use ChangesCatalog;
    use HasUuids;

    protected $fillable = ['code', 'tender', 'name', 'sort', 'active'];

    protected $attributes = ['sort' => 0, 'active' => true];

    protected function casts(): array
    {
        return ['tenant_id' => 'integer', 'tender' => Tender::class, 'sort' => 'integer', 'active' => 'boolean'];
    }

    /**
     * By tender (card, then e-wallet), then their place, then code: the till's order.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function inTillOrder(Builder $query): void
    {
        $query->orderByRaw("CASE tender WHEN 'card' THEN 0 ELSE 1 END")->orderBy('sort')->orderBy('code');
    }

    /** The place after the last of the tender's options: where a new one goes when no place is given. */
    public static function nextSort(Tender $tender): int
    {
        $last = self::query()->where('tender', $tender)->max('sort');

        return $last === null ? 0 : (int) $last + 1;
    }
}
