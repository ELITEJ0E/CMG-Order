<?php

declare(strict_types=1);

namespace App\Domain\Einvoice;

/**
 * The legal entity selling (B14a): the e-invoice's supplier, as LHDN needs it [LHDN: check]: its registered name, TIN,
 * registration number and its kind, SST and tourism tax registration numbers (null when none: "NA"), MSIC code and
 * business activity, address, phone and email. One per outlet (`outlets.supplier_id`); a Tenant may have several.
 */
final readonly class Supplier
{
    public function __construct(
        public string $name,
        public string $tin,
        public IdType $idType,
        public string $idValue,
        public ?string $sstNo,
        public ?string $tourismTaxNo,
        public string $msicCode,
        public string $businessActivity,
        public Address $address,
        public string $phone,
        public string $email,
    ) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'tin' => $this->tin,
            'id_type' => $this->idType->value,
            'id_value' => $this->idValue,
            'sst_no' => $this->sstNo,
            'tourism_tax_no' => $this->tourismTaxNo,
            'msic_code' => $this->msicCode,
            'business_activity' => $this->businessActivity,
            'address' => $this->address->toArray(),
            'phone' => $this->phone,
            'email' => $this->email,
        ];
    }

    /** @param  array<string, mixed>  $supplier */
    public static function fromArray(array $supplier): self
    {
        return new self(
            $supplier['name'],
            $supplier['tin'],
            IdType::from($supplier['id_type']),
            $supplier['id_value'],
            $supplier['sst_no'] ?? null,
            $supplier['tourism_tax_no'] ?? null,
            $supplier['msic_code'],
            $supplier['business_activity'],
            Address::fromArray($supplier['address']),
            $supplier['phone'],
            $supplier['email'],
        );
    }
}
