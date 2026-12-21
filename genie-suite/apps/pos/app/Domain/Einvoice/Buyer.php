<?php

declare(strict_types=1);

namespace App\Domain\Einvoice;

use App\Domain\Order\Commands\ReceiptRequested;
use App\Domain\Sync\PayloadReader;

/**
 * The buyer a full tax invoice is made out to (B14a), as LHDN's e-invoice needs them [LHDN: check]: their name, TIN,
 * registration or identity number and its kind, SST registration number (null when none: "NA" on the invoice), an
 * email (optional: without it the buyer has the invoice only from the receipt's link), a contact number and an
 * address.
 *
 * Personal data (PDPA): a sole proprietor's name, TIN, NRIC, phone and email are a person's. The server keeps a buyer
 * only in `tax_invoices.buyer`, encrypted; never in the order's document, the change feed, the stored command, the CDP's
 * events, the pipeline or a log.
 */
final readonly class Buyer
{
    /** LHDN's TIN shapes: one or two letters, then 8 to 12 digits (IG…, C…, EI…) [LHDN: check the TIN formats]. */
    public const TIN = '/^[A-Z]{1,2}[0-9]{8,12}$/D';

    /** A contact number in E.164, as a member's. */
    public const PHONE = '/^\+[1-9][0-9]{7,14}$/D';

    public function __construct(
        public string $name,
        public string $tin,
        public IdType $idType,
        public string $idValue,
        public ?string $sstNo,
        public ?string $email,
        public string $phone,
        public Address $address,
    ) {}

    /** The buyer of a command's payload (`buyer`); problems noted on the reader. Never repeats a value in a problem. */
    public static function read(PayloadReader $reader): self
    {
        $name = $reader->string('name', 300, 1);
        $tin = $reader->string('tin', 14, 9);
        if ($tin !== '' && preg_match(self::TIN, $tin) !== 1) {
            $reader->problem('tin', 'must be an LHDN TIN: one or two capital letters, then 8 to 12 digits');
        }
        $idType = IdType::from($reader->oneOf('id_type', IdType::values()));
        $idValue = $reader->string('id_value', 30, 1);
        $sstNo = $reader->isNull('sst_no') ? null : $reader->string('sst_no', 35, 1);
        $email = $reader->isNull('email') ? null : $reader->string('email', 254, 3);
        if ($email !== null && $email !== '' && preg_match(ReceiptRequested::EMAIL, $email) !== 1) {
            $reader->problem('email', 'must be an email address');
        }
        $phone = $reader->string('phone', 16, 9);
        if ($phone !== '' && preg_match(self::PHONE, $phone) !== 1) {
            $reader->problem('phone', 'must be a phone number in E.164, as +60123456789');
        }
        $addressReader = $reader->object('address');
        $address = $addressReader === null ? new Address('', null, null, '', '', '') : Address::read($addressReader);

        return new self($name, $tin, $idType, $idValue, $sstNo, $email, $phone, $address);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'tin' => $this->tin,
            'id_type' => $this->idType->value,
            'id_value' => $this->idValue,
            'sst_no' => $this->sstNo,
            'email' => $this->email,
            'phone' => $this->phone,
            'address' => $this->address->toArray(),
        ];
    }

    /** @param  array<string, mixed>  $buyer  one this code wrote (a command's, the stored one) */
    public static function fromArray(array $buyer): self
    {
        return new self(
            $buyer['name'],
            $buyer['tin'],
            IdType::from($buyer['id_type']),
            $buyer['id_value'],
            $buyer['sst_no'] ?? null,
            $buyer['email'] ?? null,
            $buyer['phone'],
            Address::fromArray($buyer['address']),
        );
    }
}
