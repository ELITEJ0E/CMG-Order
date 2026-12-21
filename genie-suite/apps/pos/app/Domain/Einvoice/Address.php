<?php

declare(strict_types=1);

namespace App\Domain\Einvoice;

use App\Domain\Sync\PayloadReader;

/**
 * A postal address as LHDN's e-invoice takes it [LHDN: check]: up to three lines, a postcode, a city, a state by
 * LHDN's two-digit code (`01` Johor … `14` Kuala Lumpur … `17` not applicable) and a country by ISO 3166-1 alpha-3.
 * A supplier's and a buyer's.
 */
final readonly class Address
{
    public const STATE_CODE = '/^[0-9]{2}$/D';

    public const COUNTRY_CODE = '/^[A-Z]{3}$/D';

    public function __construct(
        public string $line1,
        public ?string $line2,
        public ?string $line3,
        public string $postcode,
        public string $city,
        public string $stateCode,
        public string $countryCode = 'MYS',
    ) {}

    /** The address in a command's payload (`buyer.address`); problems noted on the reader. */
    public static function read(PayloadReader $reader): self
    {
        $line1 = $reader->string('line1', 150, 1);
        $line2 = $reader->isNull('line2') ? null : $reader->string('line2', 150, 1);
        $line3 = $reader->isNull('line3') ? null : $reader->string('line3', 150, 1);
        $postcode = $reader->string('postcode', 10, 1);
        $city = $reader->string('city', 50, 1);
        $stateCode = $reader->string('state_code', 2, 2);
        if ($stateCode !== '' && preg_match(self::STATE_CODE, $stateCode) !== 1) {
            $reader->problem('state_code', "must be LHDN's two-digit state code, as 14");
        }
        $countryCode = $reader->string('country_code', 3, 3);
        if ($countryCode !== '' && preg_match(self::COUNTRY_CODE, $countryCode) !== 1) {
            $reader->problem('country_code', 'must be an ISO 3166-1 alpha-3 code, as MYS');
        }

        return new self($line1, $line2, $line3, $postcode, $city, $stateCode, $countryCode);
    }

    /** @return array{line1: string, line2: string|null, line3: string|null, postcode: string, city: string, state_code: string, country_code: string} */
    public function toArray(): array
    {
        return [
            'line1' => $this->line1,
            'line2' => $this->line2,
            'line3' => $this->line3,
            'postcode' => $this->postcode,
            'city' => $this->city,
            'state_code' => $this->stateCode,
            'country_code' => $this->countryCode,
        ];
    }

    /** @param  array<string, mixed>  $address  one this code wrote */
    public static function fromArray(array $address): self
    {
        return new self(
            $address['line1'],
            $address['line2'] ?? null,
            $address['line3'] ?? null,
            $address['postcode'],
            $address['city'],
            $address['state_code'],
            $address['country_code'] ?? 'MYS',
        );
    }

    /** @return list<string> the address lines given, in order */
    public function lines(): array
    {
        return array_values(array_filter([$this->line1, $this->line2, $this->line3], fn (?string $line) => $line !== null && $line !== ''));
    }
}
