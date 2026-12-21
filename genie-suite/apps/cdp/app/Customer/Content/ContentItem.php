<?php

namespace App\Customer\Content;

use App\Customer\CustomerModel;
use App\Customer\Vouchers\Voucher;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A banner or a pop-up (D6), as staff saved it. Change it through Content, which keeps the one-pop-up rule, the
 * banners' order and the Change Log.
 *
 * @property int $id
 * @property int $tenant_id
 * @property ContentKind $kind
 * @property bool $on_app
 * @property bool $on_mini
 * @property string $message
 * @property string $colour
 * @property string|null $image_path
 * @property string|null $image_name
 * @property int|null $image_width
 * @property int|null $image_height
 * @property ContentButton $button
 * @property int|null $voucher_id
 * @property bool $shown
 * @property int $position
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Voucher|null $voucher
 */
class ContentItem extends CustomerModel
{
    use BelongsToTenant;

    protected $table = 'content_items';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'kind' => ContentKind::class,
            'on_app' => 'boolean',
            'on_mini' => 'boolean',
            'image_width' => 'integer',
            'image_height' => 'integer',
            'button' => ContentButton::class,
            'voucher_id' => 'integer',
            'shown' => 'boolean',
            'position' => 'integer',
        ];
    }

    /** @return BelongsTo<Voucher, $this> */
    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class);
    }

    /**
     * Where it shows, in the prototype's order: the Mobile App, then the Mini Program.
     *
     * @return list<ContentPlatform>
     */
    public function platforms(): array
    {
        return array_values(array_filter(ContentPlatform::cases(), fn (ContentPlatform $platform): bool => $this->shows($platform)));
    }

    public function shows(ContentPlatform $platform): bool
    {
        return (bool) $this->getAttribute($platform->column());
    }

    /**
     * In the order Members see them: banners first, each kind by its position.
     *
     * @param  Builder<self>  $query
     */
    public function scopeInOrder(Builder $query): void
    {
        $query->orderBy('kind')->orderBy('position')->orderBy('id');
    }

    /**
     * Those that show on the platform.
     *
     * @param  Builder<self>  $query
     */
    public function scopeOn(Builder $query, ContentPlatform $platform): void
    {
        $query->where($platform->column(), true);
    }
}
