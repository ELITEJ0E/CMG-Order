<?php

declare(strict_types=1);

namespace App\Domain\Einvoice;

/**
 * The kind of registration or identity number a taxpayer gives beside their TIN [LHDN: check]: a business
 * registration number (BRN, a company's or a business's), a MyKad or MyTentera number (NRIC, ARMY) or a passport
 * number (PASSPORT). LHDN's e-invoice names it as the scheme of the party's second identification.
 */
enum IdType: string
{
    case Brn = 'BRN';
    case Nric = 'NRIC';
    case Passport = 'PASSPORT';
    case Army = 'ARMY';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(fn (self $type) => $type->value, self::cases());
    }
}
