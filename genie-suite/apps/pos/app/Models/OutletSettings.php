<?php

namespace App\Models;

use App\Catalog\ChangesCatalog;
use App\Domain\Bill\Charges;
use App\Domain\Money\Rate;
use App\Domain\Outlet\CustomerDisplayTheme;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An outlet's own settings: its charges (B2's Charges), cash rounding, what its receipts print, its customer screen's
 * theme and its order numbers' prefix. One row per outlet, made on its first change; until then every field is its
 * default (the prototype's, plan C4).
 *
 * @property string $outlet_id
 * @property int $tenant_id
 * @property int $service_charge_bp
 * @property bool $service_charge_on_takeaway
 * @property int $tax_bp SST
 * @property bool $tax_on_takeaway
 * @property bool $cash_rounding cash rounded to 5 sen
 * @property string|null $company_name as receipts and invoices print it
 * @property string|null $sst_registration_no
 * @property string|null $receipt_header
 * @property string|null $receipt_footer
 * @property CustomerDisplayTheme $customer_display_theme
 * @property string $order_number_prefix "T" of T-0421
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
final class OutletSettings extends Model
{
    use BelongsToTenant;
    use ChangesCatalog;

    public $incrementing = false;

    protected $primaryKey = 'outlet_id';

    protected $keyType = 'string';

    protected $fillable = [
        'service_charge_bp', 'service_charge_on_takeaway', 'tax_bp', 'tax_on_takeaway', 'cash_rounding', 'company_name',
        'sst_registration_no', 'receipt_header', 'receipt_footer', 'customer_display_theme', 'order_number_prefix',
    ];

    /** The defaults, as the table's; an outlet with no row has these. */
    protected $attributes = [
        'service_charge_bp' => 1000,
        'service_charge_on_takeaway' => false,
        'tax_bp' => 600,
        'tax_on_takeaway' => true,
        'cash_rounding' => true,
        'customer_display_theme' => 'beely',
        'order_number_prefix' => 'T',
    ];

    protected function casts(): array
    {
        return [
            'tenant_id' => 'integer',
            'service_charge_bp' => 'integer',
            'service_charge_on_takeaway' => 'boolean',
            'tax_bp' => 'integer',
            'tax_on_takeaway' => 'boolean',
            'cash_rounding' => 'boolean',
            'customer_display_theme' => CustomerDisplayTheme::class,
        ];
    }

    /** The outlet's settings, or its defaults, unsaved, when it has none yet. */
    public static function of(Outlet $outlet): self
    {
        return self::query()->find($outlet->id) ?? (new self)->forceFill(['outlet_id' => $outlet->id, 'tenant_id' => $outlet->tenant_id]);
    }

    public function catalogOutletId(): ?string
    {
        return $this->outlet_id;
    }

    /** @return BelongsTo<Outlet, $this> */
    public function outlet(): BelongsTo
    {
        return $this->belongsTo(Outlet::class);
    }

    /** The charges a bill at the outlet pays. */
    public function charges(): Charges
    {
        return new Charges(
            Rate::basisPoints($this->service_charge_bp),
            $this->service_charge_on_takeaway,
            Rate::basisPoints($this->tax_bp),
            $this->tax_on_takeaway,
        );
    }
}
