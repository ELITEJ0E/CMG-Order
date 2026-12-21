<?php

namespace App\Messaging;

/**
 * The text of one SMS, as a gateway counts it (slice 9, D12). Printable ASCII goes as ASCII; anything else (Chinese,
 * emoji, accented letters) makes the whole message Unicode. One part holds 153 ASCII or 63 Unicode characters, which
 * are iSMS's limits for one credit, stricter than GSM-7's 160 and UCS-2's 70, so a text that fits fits any gateway.
 *
 * Shared by the Customer API, which sends it, and Broadcasting, which writes it: it holds no data of either.
 */
final readonly class SmsText
{
    public const int ASCII_PER_PART = 153;

    public const int UNICODE_PER_PART = 63;

    private function __construct(public string $text, public SmsEncoding $encoding, public int $length) {}

    public static function of(string $text): self
    {
        if (preg_match('/^[\x20-\x7E\n]*$/', $text) === 1) {
            return new self($text, SmsEncoding::Ascii, strlen($text));
        }

        // Unicode SMS count UTF-16 code units, so an emoji outside the basic plane takes two.
        return new self($text, SmsEncoding::Unicode, intdiv(strlen((string) mb_convert_encoding($text, 'UTF-16BE', 'UTF-8')), 2));
    }

    public function perPart(): int
    {
        return $this->encoding === SmsEncoding::Ascii ? self::ASCII_PER_PART : self::UNICODE_PER_PART;
    }

    public function parts(): int
    {
        return max(1, (int) ceil($this->length / $this->perPart()));
    }

    public function fitsOnePart(): bool
    {
        return $this->length <= $this->perPart();
    }
}
