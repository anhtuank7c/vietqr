<?php

declare(strict_types=1);

namespace anhtuank7c\VietQR\Rendering;

use anhtuank7c\VietQR\Qr\Matrix;

/**
 * Draws a QR symbol as a 1-bit grayscale PNG without any image extension.
 *
 * Each row of modules is packed into one scanline; the scanlines below it within the same module
 * are written as "same as the line above", so the cost follows the number of modules rather than
 * the number of pixels and the data deflates to almost nothing.
 */
final class PngRenderer
{
    private const DEFLATE_LEVEL = 6;

    private const BITS_TO_HEX = [
        '0000' => '0', '0001' => '1', '0010' => '2', '0011' => '3',
        '0100' => '4', '0101' => '5', '0110' => '6', '0111' => '7',
        '1000' => '8', '1001' => '9', '1010' => 'a', '1011' => 'b',
        '1100' => 'c', '1101' => 'd', '1110' => 'e', '1111' => 'f',
    ];

    /**
     * @param  int  $scale  Pixels per module.
     * @param  int  $margin  Quiet zone in modules.
     * @param  bool|null  $compress  Deflate the image data; null uses zlib when it is loaded.
     * @return string Binary PNG.
     */
    public static function render(Matrix $matrix, int $scale, int $margin, ?bool $compress = null): string
    {
        $pixels = ($matrix->size + 2 * $margin) * $scale;

        // In a 1-bit grayscale PNG a set bit is white. Scanlines are padded to a whole byte.
        $light = str_repeat('1', $scale);
        $dark = str_repeat('0', $scale);
        $side = str_repeat('1', $margin * $scale);
        $padding = str_repeat('0', (8 - $pixels % 8) % 8);

        // Filter type 2 ("Up") with all-zero differences repeats the previous scanline.
        $same = "\x02".str_repeat("\x00", intdiv($pixels + 7, 8));
        $below = str_repeat($same, $scale - 1);

        $blank = $margin > 0
            ? self::scanline(str_repeat('1', $pixels).$padding).str_repeat($same, $margin * $scale - 1)
            : '';

        $raw = $blank;
        foreach ($matrix->rows as $row) {
            $raw .= self::scanline($side.strtr($row, ['0' => $light, '1' => $dark]).$side.$padding).$below;
        }
        $raw .= $blank;

        $compress ??= function_exists('gzcompress');

        return "\x89PNG\r\n\x1a\n"
            // Width, height, bit depth 1, color type 0 (grayscale), deflate, no filter, no interlace.
            .self::chunk('IHDR', pack('NNCCCCC', $pixels, $pixels, 1, 0, 0, 0, 0))
            .self::chunk('IDAT', $compress ? (string) gzcompress($raw, self::DEFLATE_LEVEL) : self::stored($raw))
            .self::chunk('IEND', '');
    }

    /** A scanline: filter type 0 followed by the packed pixels. */
    private static function scanline(string $bits): string
    {
        return "\x00".pack('H*', strtr($bits, self::BITS_TO_HEX));
    }

    private static function chunk(string $type, string $data): string
    {
        return pack('N', strlen($data)).$type.$data.pack('N', crc32($type.$data));
    }

    /** A zlib stream of stored (uncompressed) blocks, for PHP builds without zlib. */
    private static function stored(string $data): string
    {
        $stream = "\x78\x01";
        $blocks = str_split($data, 0xFFFF);
        $last = count($blocks) - 1;
        foreach ($blocks as $i => $block) {
            $length = strlen($block);
            $stream .= pack('Cvv', $i === $last ? 1 : 0, $length, ~$length & 0xFFFF).$block;
        }

        return $stream.hash('adler32', $data, true);
    }
}
