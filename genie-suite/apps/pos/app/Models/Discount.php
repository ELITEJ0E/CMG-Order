<?php

namespace App\Models;

use App\Catalog\ChangesCatalog;
use App\Domain\Money\Money;
use App\Domain\Money\Rate;
use App\Domain\Order\Discount as DomainDiscount;
use App\Domain\Order\DiscountLevel;
use App\Domain\Order\DiscountSchedule;
use App\Domain\Staff\Permission;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A discount the POS owns (plan C3: member vouchers and points are the CDP's), one of the Tenant's: a percentage with
 * an optional cap, or a flat amount, off the bill or off one item of a category; offered every day or on some days;
 * some need a manager. B2's App\Domain\Order\Discount prices it.
 *
 * @property string $id
 * @property int $tenant_id
 * @property string $code unique per Tenant
 * @property string $name
 * @property string|null $description what the cashier checks, "For guests aged 60+, check ID at counter"
 * @property DiscountLevel $level
 * @property int|null $percent_bp
 * @property int|null $amount sen
 * @property int|null $cap sen, on a percentage only
 * @property string|null $category_id an item discount's category
 * @property Permission|null $requires_permission
 * @property list<int>|null $days ISO days of the week it is offered on; null for every day
 * @property int $sort
 * @property bool $active
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Category|null $category
 */
final class Discount extends Model
{
    use BelongsToTenant;
    use ChangesCatalog;
    use HasUuids;

    protected $fillable = [
        'code', 'name', 'description', 'level', 'percent_bp', 'amount', 'cap', 'category_id', 'requires_permission',
        'days', 'sort', 'active',
    ];

    protected $attributes = ['sort' => 0, 'active' => true];

    protected function casts(): array
    {
        return [
            'tenant_id' => 'integer',
            'level' => DiscountLevel::class,
            'percent_bp' => 'integer',
            'amount' => 'integer',
            'cap' => 'integer',
            'requires_permission' => Permission::class,
            'days' => 'array',
            'sort' => 'integer',
            'active' => 'boolean',
        ];
    }

    /** @return BelongsTo<Category, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /** The discount as the bill prices it. */
    public function toDomain(): DomainDiscount
    {
        $cap = $this->cap === null ? null : Money::sen($this->cap);

        return match (true) {
            $this->level === DiscountLevel::Bill && $this->percent_bp !== null => DomainDiscount::billPercentage($this->id, Rate::basisPoints($this->percent_bp), $cap),
            $this->level === DiscountLevel::Bill => DomainDiscount::billAmount($this->id, Money::sen((int) $this->amount)),
            $this->percent_bp !== null => DomainDiscount::itemPercentage($this->id, (string) $this->category_id, Rate::basisPoints($this->percent_bp), $cap),
            default => DomainDiscount::itemAmount($this->id, (string) $this->category_id, Money::sen((int) $this->amount)),
        };
    }

    public function schedule(): DiscountSchedule
    {
        return new DiscountSchedule($this->days ?? []);
    }
}
