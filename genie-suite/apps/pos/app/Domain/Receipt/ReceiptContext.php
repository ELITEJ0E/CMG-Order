<?php

declare(strict_types=1);

namespace App\Domain\Receipt;

use App\Domain\Money\Rate;
use DateTimeZone;

/**
 * What a receipt prints besides the order: the outlet's receipt settings (company name, SST registration number,
 * header and footer), the outlet's and counter's names, the staff's short names, the outlet's time zone and charge
 * rates, and where the e-receipt page is served.
 */
final readonly class ReceiptContext
{
    /**
     * @param  array<string, string>  $staffNames  short names by staff ID
     * @param  string  $receiptBaseUrl  the e-receipt page's URL with the token left off, "https://pos.example/r/"
     */
    public function __construct(
        public ?string $companyName,
        public ?string $sstRegistrationNo,
        public ?string $header,
        public ?string $footer,
        public string $outletName,
        public ?string $counterName,
        public DateTimeZone $timezone,
        public Rate $serviceChargeRate,
        public Rate $taxRate,
        public string $receiptBaseUrl,
        public array $staffNames,
    ) {}

    public function staffName(?string $id): ?string
    {
        return $id === null ? null : ($this->staffNames[$id] ?? null);
    }
}
