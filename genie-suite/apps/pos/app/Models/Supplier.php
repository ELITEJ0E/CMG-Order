<?php

namespace App\Models;

use App\Domain\Einvoice\Address;
use App\Domain\Einvoice\IdType;
use App\Domain\Einvoice\Supplier as SupplierDocument;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * The legal entity an outlet sells as (B14a): the e-invoice's supplier, with its TIN and LHDN data, behind the admin API
 * until the Back Office models companies. An outlet with none (`outlets.supplier_id` null), or whose supplier has
 * `einvoicing` off, offers no tax invoices. Its MyInvois credentials are its own only when it does not go through
 * Genie as intermediary; the secret is encrypted and never answered.
 *
 * @property string $id
 * @property int $tenant_id
 * @property string $name its registered name
 * @property string $tin
 * @property IdType $id_type
 * @property string $id_value
 * @property string|null $sst_no
 * @property string|null $tourism_tax_no
 * @property string $msic_code
 * @property string $business_activity
 * @property array<string, string|null> $address {line1, line2, line3, postcode, city, state_code, country_code}
 * @property string $phone
 * @property string $email
 * @property bool $einvoicing
 * @property string|null $einvoicing_from the first business date its outlets' sales are e-invoiced (B14c), Y-m-d
 * @property string|null $client_id
 * @property string|null $client_secret
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
final class Supplier extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected $fillable = [
        'name', 'tin', 'id_type', 'id_value', 'sst_no', 'tourism_tax_no', 'msic_code', 'business_activity', 'address',
        'phone', 'email', 'einvoicing', 'einvoicing_from', 'client_id', 'client_secret',
    ];

    protected $hidden = ['client_secret'];

    protected $attributes = ['einvoicing' => false];

    protected function casts(): array
    {
        return [
            'tenant_id' => 'integer',
            'id_type' => IdType::class,
            'address' => 'array',
            'einvoicing' => 'boolean',
            'client_secret' => 'encrypted',
        ];
    }

    /** @return HasMany<Outlet, $this> */
    public function outlets(): HasMany
    {
        return $this->hasMany(Outlet::class);
    }

    /** @return HasMany<TaxInvoice, $this> */
    public function taxInvoices(): HasMany
    {
        return $this->hasMany(TaxInvoice::class);
    }

    /** The supplier as the e-invoice's domain takes it. */
    public function toDocument(): SupplierDocument
    {
        return new SupplierDocument(
            name: $this->name,
            tin: $this->tin,
            idType: $this->id_type,
            idValue: $this->id_value,
            sstNo: $this->sst_no,
            tourismTaxNo: $this->tourism_tax_no,
            msicCode: $this->msic_code,
            businessActivity: $this->business_activity,
            address: Address::fromArray($this->address),
            phone: $this->phone,
            email: $this->email,
        );
    }
}
