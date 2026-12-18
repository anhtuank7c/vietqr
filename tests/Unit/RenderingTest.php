<?php

declare(strict_types=1);

namespace anhtuank7c\VietQR\Tests\Unit;

use anhtuank7c\VietQR\Qr\Encoder;
use anhtuank7c\VietQR\Qr\Matrix;
use anhtuank7c\VietQR\Rendering\JpegRenderer;
use anhtuank7c\VietQR\Rendering\PngRenderer;
use anhtuank7c\VietQR\Rendering\SvgRenderer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class RenderingTest extends TestCase
{
    private const TEXT = '00020101021238560010A0000007270126000697041501121133666688880208QRIBFTTA530370454067900005802VN62240820dong qop quy vac xin6304528C';

    /**
     * @return iterable<string, array{int, int, bool}>
     */
    public static function pngOptions(): iterable
    {
        yield 'default' => [10, 4, true];
        yield 'one pixel per module' => [1, 4, true];
        yield 'odd scale, width not a whole byte' => [3, 1, true];
        yield 'no quiet zone' => [5, 0, true];
        yield 'without zlib' => [7, 2, false];
        yield 'without zlib, more than one stored block' => [16, 4, false];
    }

    #[DataProvider('pngOptions')]
    public function test_png_pixels_match_the_symbol(int $scale, int $margin, bool $compress): void
    {
        $matrix = Encoder::encode(self::TEXT);
        $png = PngRenderer::render($matrix, $scale, $margin, $compress);

        [$width, $height, $pixels] = self::decodePng($png);

        $this->assertSame(($matrix->size + 2 * $margin) * $scale, $width);
        $this->assertSame($width, $height);
        $this->assertSame(self::expectedPixels($matrix, $scale, $margin), $pixels);
    }

    public function test_png_is_small(): void
    {
        $png = PngRenderer::render(Encoder::encode(self::TEXT), 10, 4);

        $this->assertLessThan(2500, strlen($png));
    }

    public function test_svg_draws_exactly_the_dark_modules(): void
    {
        $matrix = Encoder::encode(self::TEXT);
        $svg = SvgRenderer::render($matrix, 300, 4);
        $modules = $matrix->size + 8;

        $this->assertStringStartsWith('<svg xmlns="http://www.w3.org/2000/svg" width="300" height="300" viewBox="0 0 '.$modules.' '.$modules.'"', $svg);
        $this->assertStringEndsWith('</svg>', $svg);
        // Markup is built from numbers only.
        $this->assertSame(1, preg_match('/\A<svg [a-zA-Z0-9=":\/. #-]+><rect [a-z0-9="# ]+\/><path fill="#000000" d="[MhvzZ0-9 -]+"\/><\/svg>\z/', $svg));

        // Paint the rectangles of the path back onto a grid and compare it with the symbol.
        $grid = array_fill(0, $modules, str_repeat('0', $modules));
        preg_match_all('/M(\d+) (\d+)h(\d+)v1h-(\d+)z/', $svg, $rects, PREG_SET_ORDER);
        $this->assertNotEmpty($rects);
        foreach ($rects as [, $x, $y, $w, $back]) {
            $this->assertSame($w, $back);
            $grid[(int) $y] = substr_replace($grid[(int) $y], str_repeat('1', (int) $w), (int) $x, (int) $w);
        }

        $expected = array_fill(0, $modules, str_repeat('0', $modules));
        foreach ($matrix->rows as $y => $row) {
            $expected[$y + 4] = '0000'.$row.'0000';
        }
        $this->assertSame($expected, $grid);
    }

    public function test_jpeg_is_a_readable_image_of_the_symbol(): void
    {
        if (! JpegRenderer::isAvailable()) {
            $this->markTestSkipped('The GD extension with JPEG support is not installed.');
        }

        $matrix = Encoder::encode(self::TEXT);
        $jpeg = JpegRenderer::render($matrix, 8, 4);
        $image = imagecreatefromstring($jpeg);

        $this->assertSame("\xFF\xD8\xFF", substr($jpeg, 0, 3));
        $this->assertNotFalse($image);
        $this->assertSame(($matrix->size + 8) * 8, imagesx($image));

        // Sample the centre of every module: JPEG is lossy, so compare against mid-gray.
        foreach ($matrix->rows as $y => $row) {
            for ($x = 0; $x < $matrix->size; $x++) {
                $rgb = imagecolorat($image, ($x + 4) * 8 + 4, ($y + 4) * 8 + 4);
                $this->assertSame($row[$x] === '1', ($rgb & 0xFF) < 128, "module {$x},{$y}");
            }
        }
    }

    /**
     * The pixels a renderer must produce: one string per scanline, '1' for black.
     *
     * @return list<string>
     */
    private static function expectedPixels(Matrix $matrix, int $scale, int $margin): array
    {
        $width = ($matrix->size + 2 * $margin) * $scale;
        $blank = array_fill(0, $margin * $scale, str_repeat('0', $width));
        $side = str_repeat('0', $margin * $scale);

        $lines = $blank;
        foreach ($matrix->rows as $row) {
            $line = $side;
            foreach (str_split($row) as $module) {
                $line .= str_repeat($module, $scale);
            }
            array_push($lines, ...array_fill(0, $scale, $line.$side));
        }

        return array_merge($lines, $blank);
    }

    /**
     * A minimal PNG reader for 1-bit grayscale images, independent of the renderer and of GD:
     * checks the chunk structure and checksums, inflates the data and undoes the scanline filters.
     *
     * @return array{int, int, list<string>} Width, height and one string per scanline, '1' for black.
     */
    private static function decodePng(string $png): array
    {
        self::assertSame("\x89PNG\r\n\x1a\n", substr($png, 0, 8));

        $chunks = [];
        for ($offset = 8; $offset < strlen($png);) {
            ['length' => $length] = unpack('Nlength', $png, $offset);
            $type = substr($png, $offset + 4, 4);
            $data = substr($png, $offset + 8, $length);
            ['crc' => $crc] = unpack('Ncrc', $png, $offset + 8 + $length);
            self::assertSame(crc32($type.$data), $crc, "checksum of {$type}");
            $chunks[] = [$type, $data];
            $offset += 12 + $length;
        }
        self::assertSame(['IHDR', 'IDAT', 'IEND'], array_column($chunks, 0));

        $header = unpack('Nwidth/Nheight/Cdepth/Ccolor/Ccompression/Cfilter/Cinterlace', $chunks[0][1]);
        self::assertSame([1, 0, 0, 0, 0], [$header['depth'], $header['color'], $header['compression'], $header['filter'], $header['interlace']]);

        $raw = gzuncompress($chunks[1][1]);
        self::assertNotFalse($raw, 'the image data is a valid zlib stream');

        $stride = intdiv($header['width'] + 7, 8);
        self::assertSame(($stride + 1) * $header['height'], strlen($raw));

        $lines = [];
        $previous = str_repeat("\x00", $stride);
        foreach (str_split($raw, $stride + 1) as $scanline) {
            $bytes = substr($scanline, 1);
            if ($scanline[0] === "\x02") {
                // Up: each byte is the difference to the byte above.
                for ($i = 0; $i < $stride; $i++) {
                    $bytes[$i] = chr((ord($bytes[$i]) + ord($previous[$i])) & 0xFF);
                }
            } else {
                self::assertSame("\x00", $scanline[0], 'only the None and Up filters are used');
            }
            $previous = $bytes;

            $bits = '';
            foreach (unpack('C*', $bytes) as $byte) {
                $bits .= str_pad(decbin($byte), 8, '0', STR_PAD_LEFT);
            }
            // A set bit is white.
            $lines[] = strtr(substr($bits, 0, $header['width']), '01', '10');
        }

        return [$header['width'], $header['height'], $lines];
    }
}
