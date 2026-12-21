<?php

namespace App\Messaging;

/**
 * The line every marketing SMS ends with (slice 9d, ADR-037): `Opt out: {base}/o/{code}`, the code being the Member's
 * own. Its length is fixed, so Broadcasting counts it before a text is saved and the Customer API adds it when each
 * SMS is sent, from the same setting. Shared by both, like SmsText: it holds no data of either.
 */
final class OptOutLink
{
    /** A Member's code: 10 characters of `[0-9A-Za-z]`, about 59 bits (D2). */
    public const int CODE_LENGTH = 10;

    public const string LABEL = "\nOpt out: ";

    /** What the editor and the review show in place of a Member's code. */
    private const string SAMPLE_CODE = 'Ab3xK9mQ2p';

    /**
     * The line for one Member's code.
     */
    public static function line(string $code): string
    {
        return self::LABEL.self::url($code);
    }

    /**
     * The page the code opens.
     */
    public static function url(string $code): string
    {
        return self::base().'/o/'.$code;
    }

    /**
     * The line as staff see it, with a sample code: as long as every Member's.
     */
    public static function sample(): string
    {
        return self::line(self::SAMPLE_CODE);
    }

    /**
     * The characters the line takes from one SMS part.
     */
    public static function length(): int
    {
        return strlen(self::sample());
    }

    /**
     * Staff's text with a Member's line added.
     */
    public static function append(SmsText $text, string $code): SmsText
    {
        return SmsText::of($text->text.self::line($code));
    }

    /**
     * A new Member's code (D2).
     */
    public static function newCode(): string
    {
        $alphabet = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz';
        $code = '';

        for ($i = 0; $i < self::CODE_LENGTH; $i++) {
            $code .= $alphabet[random_int(0, 61)];
        }

        return $code;
    }

    /**
     * `OPT_OUT_LINK_BASE`, or the CDP's own address (D4), without a trailing slash.
     */
    private static function base(): string
    {
        return rtrim((string) (config('cdp.sms.opt_out_link_base') ?: config('app.url')), '/');
    }
}
