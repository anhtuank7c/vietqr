<?php

declare(strict_types=1);

namespace anhtuank7c\VietQR\Rendering;

use anhtuank7c\VietQR\Exceptions\UnsupportedFormatException;
use anhtuank7c\VietQR\Qr\Matrix;

/**
 * Draws a QR symbol as a JPEG. PHP has no JPEG encoder of its own, so this needs the GD extension.
 */
final class JpegRenderer
{
    public static function isAvailable(): bool
    {
        return function_exists('imagecreatefromstring') && function_exists('imagejpeg');
    }

    /**
     * @param  int  $scale  Pixels per module.
     * @param  int  $margin  Quiet zone in modules.
     * @param  int  $quality  1 to 100.
     * @return string Binary JPEG.
     *
     * @throws UnsupportedFormatException
     */
    public static function render(Matrix $matrix, int $scale, int $margin, int $quality = 90): string
    {
        if (! self::isAvailable()) {
            throw new UnsupportedFormatException('JPEG output needs the GD extension with JPEG support; use png or svg instead.');
        }

        $image = imagecreatefromstring(PngRenderer::render($matrix, $scale, $margin));
        if ($image === false) {
            throw new UnsupportedFormatException('GD could not read the generated image.');
        }

        ob_start();
        try {
            $written = imagejpeg($image, null, max(1, min(100, $quality)));
        } finally {
            $jpeg = (string) ob_get_clean();
        }

        if (! $written || $jpeg === '') {
            throw new UnsupportedFormatException('GD could not encode the JPEG image.');
        }

        return $jpeg;
    }
}
