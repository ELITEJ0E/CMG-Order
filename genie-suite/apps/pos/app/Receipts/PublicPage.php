<?php

namespace App\Receipts;

/**
 * The address of a page a customer opens on their own phone: under APP_URL, never the address the device reached the
 * server by, which may be open to the outlet's network alone.
 */
final class PublicPage
{
    public static function url(string $path): string
    {
        return rtrim((string) config('app.url'), '/').'/'.$path;
    }
}
