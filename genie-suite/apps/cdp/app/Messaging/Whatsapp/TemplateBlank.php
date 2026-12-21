<?php

namespace App\Messaging\Whatsapp;

/**
 * A blank a template may hold, such as {{first_name}}, filled in for each Member when it is sent, and the example
 * Meta is shown for it when the template is reviewed.
 */
enum TemplateBlank: string
{
    case FirstName = 'first_name';
    case VoucherName = 'voucher_name';
    case VoucherExpiry = 'voucher_expiry';
    case PointsBalance = 'points_balance';
    case LastOutlet = 'last_outlet';
    case Points = 'points';
    case ExpiryDate = 'expiry_date';
    case ToNextTier = 'to_next_tier';
    case NextTier = 'next_tier';
    case Tier = 'tier';
    case Occasion = 'occasion';
    case Notice = 'notice';

    /** A blank as it is written in a template's text: `{{ first_name }}` and `{{first_name}}` alike. */
    public const string PATTERN = '/\{\{\s*([a-z0-9_]+)\s*\}\}/i';

    public function label(): string
    {
        return match ($this) {
            self::FirstName => 'First name',
            self::VoucherName => 'Voucher name',
            self::VoucherExpiry => 'Voucher expiry date',
            self::PointsBalance => 'Points balance',
            self::LastOutlet => 'Last outlet visited',
            self::Points => 'Points',
            self::ExpiryDate => 'Points expiry date',
            self::ToNextTier => 'Spend to next tier',
            self::NextTier => 'Next tier',
            self::Tier => 'Tier',
            self::Occasion => 'Occasion',
            self::Notice => 'Notice',
        };
    }

    public function example(): string
    {
        return match ($this) {
            self::FirstName => 'Aisyah',
            self::VoucherName => 'Free Fries with any meal',
            self::VoucherExpiry => '30 Nov',
            self::PointsBalance => '1,240',
            self::LastOutlet => 'Suria KLCC',
            self::Points => '320',
            self::ExpiryDate => '8 Dec',
            self::ToNextTier => 'RM 36 of spend',
            self::NextTier, self::Tier => 'Gold',
            self::Occasion => 'Hari Raya',
            self::Notice => 'we close at 6pm on Deepavali, 8 Nov.',
        };
    }

    /**
     * The blanks in a text, in the order they first appear, each once, lowercased; unknown names included.
     *
     * @return list<string>
     */
    public static function in(?string $text): array
    {
        preg_match_all(self::PATTERN, (string) $text, $matches);

        return array_values(array_unique(array_map(strtolower(...), $matches[1])));
    }
}
