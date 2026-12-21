<?php

namespace App\Broadcasting;

use App\Messaging\OptOutLink;
use App\Messaging\SmsEncoding;
use App\Messaging\SmsText;
use App\Messaging\Whatsapp\TemplateBlank;
use App\Models\Tenant;
use App\Tenancy\CurrentTenant;

/**
 * Staff's text as it is sent (slice 9), from a template or a Broadcast (slice 10b, D3): `RM0 {brand}: ` first, as
 * Malaysian rules require of marketing SMS (D6; CDP prototype v1.1, K2c), the brand being the Tenant's name (D7), then
 * staff's text, then the opt-out link the Customer API adds to each Member's SMS (slice 9d, ADR-037). English only for
 * now (D15): printable ASCII. It may run to MAX_PARTS parts, each billed (K2c). Its blanks, such as {{first_name}},
 * are filled for each Member as it goes out, from the Broadcast's fills.
 */
final class BroadcastText
{
    public const string RM0 = 'RM0 ';

    public const string BRAND = '{brand}';

    /** The parts one SMS may run to, the opt-out link included: about 430 characters of staff's text. */
    public const int MAX_PARTS = 3;

    /**
     * What every marketing SMS starts with.
     */
    public static function head(string $brand): string
    {
        return self::RM0.$brand.': ';
    }

    public static function compose(string $body, string $brand): SmsText
    {
        return SmsText::of(self::head($brand).str_replace(self::BRAND, $brand, self::body($body, $brand)));
    }

    /**
     * Staff's text without the head, which is added for them: a text written with `RM0` or the brand first, as the
     * midfi's were, keeps neither, so neither is sent twice.
     */
    public static function body(string $body, string $brand): string
    {
        $brands = implode('|', array_filter([preg_quote(self::BRAND, '/'), preg_quote(trim($brand), '/')]));
        $body = trim(self::normalise($body));

        return trim((string) preg_replace('/^(RM0(\.0+)?\s*)?(('.$brands.')\s*:\s*)?/i', '', $body));
    }

    /**
     * Why a composed text cannot be sent, if it cannot: it must be English (D15) and, with the opt-out link, run to no
     * more than MAX_PARTS parts. A template passed both when it was saved, but the Tenant's name may have changed since.
     */
    public static function refusal(SmsText $text): ?string
    {
        return match (true) {
            $text->encoding !== SmsEncoding::Ascii => __('Only English SMS can be sent for now. Edit the message, then send.'),
            ! self::fits($text) => __('The message is now longer than :parts SMS. Shorten it, then send.', ['parts' => self::MAX_PARTS]),
            default => null,
        };
    }

    /**
     * Why staff's text cannot be saved, if it cannot: it may fill in only `{brand}` and the blanks the Broadcast has
     * fills for, must be English (D15), may hold no link or phone number (Malaysian networks block SMS with either:
     * prototype v1.1), and with the head and the opt-out link must run to no more than MAX_PARTS parts. A template and
     * a Broadcast are held to it alike.
     *
     * @param  list<string>  $blanks  the blanks it may hold
     */
    public static function problem(string $body, array $blanks = []): ?string
    {
        $unknown = self::unknownPlaceholders($body, $blanks);

        if ($unknown !== []) {
            return __('Only {brand} can be filled in. Remove :placeholders.', ['placeholders' => implode(', ', $unknown)]);
        }

        $nonEnglish = self::nonEnglish($body);

        if ($nonEnglish !== []) {
            return __('SMS are in English only for now. Remove :characters.', ['characters' => implode(' ', $nonEnglish)]);
        }

        $brand = self::brand();

        if (self::nonEnglish($brand) !== []) {
            return __('Your brand name, :brand, is not in English, so SMS cannot be sent yet.', ['brand' => $brand]);
        }

        $body = self::body($body, $brand);

        if (self::hasLink($body)) {
            return __('Take out the link. Malaysian networks block SMS with links.');
        }

        if (self::hasPhoneNumber($body)) {
            return __('Take out the phone number. Malaysian networks block SMS with phone numbers.');
        }

        $text = self::compose($body, $brand);

        if (! self::fits($text)) {
            return __('With RM0, your brand and the opt-out link, the message runs to :count SMS. At most :parts can be sent.', [
                'count' => self::parts($text),
                'parts' => self::MAX_PARTS,
            ]);
        }

        return null;
    }

    /**
     * The parts a composed text runs to with any Member's opt-out link: every code is as long.
     */
    public static function parts(SmsText $text): int
    {
        return SmsText::of($text->text.OptOutLink::sample())->parts();
    }

    /**
     * Whether a composed text and any Member's opt-out link run to no more than MAX_PARTS parts.
     */
    public static function fits(SmsText $text): bool
    {
        return self::parts($text) <= self::MAX_PARTS;
    }

    /**
     * Whether staff's text holds a link: a web address, or a word ending in a common domain.
     */
    public static function hasLink(string $body): bool
    {
        return preg_match('/(https?:\/\/|www\.)\S+|\b[a-z0-9-]+\.(com|my|net|org|io|co|app|link|ly|asia)(\.[a-z]{2})?\b/i', $body) === 1;
    }

    /**
     * Whether staff's text holds a phone number: a run of 9 or more digits, spaces and dashes between them allowed.
     */
    public static function hasPhoneNumber(string $body): bool
    {
        preg_match_all('/\+?\d[\d\s-]{7,}\d/', $body, $matches);

        return array_any($matches[0], fn (string $run): bool => strlen((string) preg_replace('/\D/', '', $run)) >= 9);
    }

    /**
     * The composed text as staff see it before it is sent: with the opt-out link, its code a sample.
     */
    public static function preview(SmsText $text): string
    {
        return $text->text.OptOutLink::sample();
    }

    /**
     * What `{brand}` becomes for the current Tenant: its name.
     */
    public static function brand(): string
    {
        return (string) Tenant::query()->whereKey(app(CurrentTenant::class)->id())->value('name');
    }

    /**
     * Line breaks as one `\n`, the way the text is counted and sent.
     */
    public static function normalise(string $body): string
    {
        return str_replace(["\r\n", "\r"], "\n", $body);
    }

    /**
     * The characters an English SMS cannot hold (D15): anything but printable ASCII and line breaks, such as Chinese,
     * emoji, accented letters or curly quotes.
     *
     * @return list<string>
     */
    public static function nonEnglish(string $text): array
    {
        preg_match_all('/[^\x20-\x7E\n]/u', self::normalise($text), $matches);

        return array_values(array_unique($matches[0]));
    }

    /**
     * The placeholders in a body that nothing would fill: any but `{brand}` and the blanks given.
     *
     * @param  list<string>  $blanks
     * @return list<string>
     */
    public static function unknownPlaceholders(string $body, array $blanks = []): array
    {
        $known = array_map(fn (string $blank): string => '{{'.$blank.'}}', $blanks);
        // A blank written with spaces, {{ first_name }}, is the same blank.
        $body = (string) preg_replace(TemplateBlank::PATTERN, '{{$1}}', $body);
        preg_match_all('/\{\{[^{}]*\}\}|\{[^{}]*\}/u', $body, $matches);

        return array_values(array_unique(array_diff($matches[0], [self::BRAND], $known)));
    }
}
