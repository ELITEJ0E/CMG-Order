<?php

namespace App\Http\Admin;

use App\Domain\Einvoice\Address;
use App\Domain\Einvoice\Buyer;
use App\Domain\Einvoice\IdType;
use App\Domain\Order\Commands\ReceiptRequested;
use Illuminate\Validation\Rule;

/**
 * The admin API's rules for a supplier's and a buyer's LHDN fields (B14a): the same limits as the
 * `TaxInvoiceRequested` command's buyer (resources/contracts/sync/commands/TaxInvoiceRequested.schema.json).
 */
final class EinvoiceRules
{
    /**
     * An address's rules under `$prefix` (e.g. `address`), every key required, or `sometimes` for a change.
     *
     * @return array<string, list<mixed>>
     */
    public static function address(string $prefix, bool $required = true): array
    {
        $presence = $required ? 'required' : 'sometimes';

        return [
            $prefix => [$presence, 'array:line1,line2,line3,postcode,city,state_code,country_code'],
            "{$prefix}.line1" => ["required_with:{$prefix}", 'string', 'max:150'],
            "{$prefix}.line2" => ['present_with:'.$prefix, 'nullable', 'string', 'max:150'],
            "{$prefix}.line3" => ['present_with:'.$prefix, 'nullable', 'string', 'max:150'],
            "{$prefix}.postcode" => ["required_with:{$prefix}", 'string', 'max:10'],
            "{$prefix}.city" => ["required_with:{$prefix}", 'string', 'max:50'],
            "{$prefix}.state_code" => ["required_with:{$prefix}", 'string', 'regex:'.Address::STATE_CODE],
            "{$prefix}.country_code" => ["required_with:{$prefix}", 'string', 'regex:'.Address::COUNTRY_CODE],
        ];
    }

    /** @return list<mixed> */
    public static function tin(bool $required = true): array
    {
        return [$required ? 'required' : 'sometimes', 'string', 'min:9', 'max:14', 'regex:'.Buyer::TIN];
    }

    /** @return list<mixed> */
    public static function idType(bool $required = true): array
    {
        return [$required ? 'required' : 'sometimes', 'string', Rule::in(IdType::values())];
    }

    /** @return list<mixed> */
    public static function phone(bool $required = true): array
    {
        return [$required ? 'required' : 'sometimes', 'string', 'max:16', 'regex:'.Buyer::PHONE];
    }

    /** @return list<mixed> */
    public static function email(bool $required = true): array
    {
        return [$required ? 'required' : 'sometimes', 'string', 'max:254', 'regex:'.ReceiptRequested::EMAIL];
    }
}
