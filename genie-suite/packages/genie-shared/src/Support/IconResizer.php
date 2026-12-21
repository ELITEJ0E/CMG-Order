<?php

declare(strict_types=1);

namespace Genie\Shared\Support;

/**
 * Resizes an uploaded icon to a fixed square PNG so it fits UI slots (e.g. the
 * mini program nav bar). The image is scaled to fit ("contain"), centred, and
 * padded with transparency — never cropped or stretched.
 *
 * Needs PHP's GD extension. When GD is unavailable or the image can't be
 * decoded, returns null and the caller should keep the original file (the mini
 * still sizes it with CSS). The portal also resizes in the browser before
 * upload, so this is the server-side safety net.
 */
final class IconResizer
{
    public static function available(): bool
    {
        return function_exists('imagecreatefromstring') && function_exists('imagepng');
    }

    /**
     * @return string|null PNG bytes, or null if resizing isn't possible
     */
    public static function squarePng(string $bytes, int $size): ?string
    {
        if (! self::available() || $bytes === '' || $size < 1) {
            return null;
        }

        $src = @imagecreatefromstring($bytes);
        if ($src === false) {
            return null;
        }

        $w = imagesx($src);
        $h = imagesy($src);
        if ($w < 1 || $h < 1) {
            imagedestroy($src);

            return null;
        }

        $scale = min($size / $w, $size / $h);
        $dw = max(1, (int) round($w * $scale));
        $dh = max(1, (int) round($h * $scale));

        $dst = imagecreatetruecolor($size, $size);
        imagealphablending($dst, false);
        imagesavealpha($dst, true);
        imagefilledrectangle($dst, 0, 0, $size - 1, $size - 1, imagecolorallocatealpha($dst, 0, 0, 0, 127));
        imagealphablending($dst, true);

        imagecopyresampled(
            $dst, $src,
            (int) floor(($size - $dw) / 2), (int) floor(($size - $dh) / 2),
            0, 0, $dw, $dh, $w, $h,
        );
        imagealphablending($dst, false);
        imagesavealpha($dst, true);

        ob_start();
        imagepng($dst, null, 9);
        $png = (string) ob_get_clean();

        imagedestroy($src);
        imagedestroy($dst);

        return $png !== '' ? $png : null;
    }
}
