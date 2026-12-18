<?php

declare(strict_types=1);

namespace anhtuank7c\VietQR\Qr;

use anhtuank7c\VietQR\Exceptions\DataTooLongException;
use RuntimeException;

/**
 * QR Code encoder (Model 2, versions 1 to 40, numeric / alphanumeric / byte modes).
 *
 * A PHP port of the QR Code generator library by Project Nayuki, which is what vietqr-node
 * embeds; it produces the same symbol for the same text.
 *
 * Copyright (c) Project Nayuki. (MIT License)
 * https://www.nayuki.io/page/qr-code-generator-library
 *
 * Permission is hereby granted, free of charge, to any person obtaining a copy of
 * this software and associated documentation files (the "Software"), to deal in
 * the Software without restriction, including without limitation the rights to
 * use, copy, modify, merge, publish, distribute, sublicense, and/or sell copies of
 * the Software, and to permit persons to whom the Software is furnished to do so,
 * subject to the following conditions:
 * - The above copyright notice and this permission notice shall be included in
 *   all copies or substantial portions of the Software.
 * - The Software is provided "as is", without warranty of any kind, express or
 *   implied, including but not limited to the warranties of merchantability,
 *   fitness for a particular purpose and noninfringement. In no event shall the
 *   authors or copyright holders be liable for any claim, damages or other
 *   liability, whether in an action of contract, tort or otherwise, arising from,
 *   out of or in connection with the Software or the use or other dealings in the
 *   Software.
 *
 * The port keeps the whole symbol in strings (one byte per module) so that masking and
 * mask scoring run as native string operations instead of PHP loops over every module:
 * a row-major copy and a column-major copy, each line ending with "\n".
 */
final class Encoder
{
    public const MIN_VERSION = 1;

    public const MAX_VERSION = 40;

    private const ECC_CODEWORDS_PER_BLOCK = [
        [-1, 7, 10, 15, 20, 26, 18, 20, 24, 30, 18, 20, 24, 26, 30, 22, 24, 28, 30, 28, 28, 28, 28, 30, 30, 26, 28, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30],
        [-1, 10, 16, 26, 18, 24, 16, 18, 22, 22, 26, 30, 22, 22, 24, 24, 28, 28, 26, 26, 26, 26, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28],
        [-1, 13, 22, 18, 26, 18, 24, 18, 22, 20, 24, 28, 26, 24, 20, 30, 24, 28, 28, 26, 30, 28, 30, 30, 30, 30, 28, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30],
        [-1, 17, 28, 22, 16, 22, 28, 26, 26, 24, 28, 24, 28, 22, 24, 24, 30, 28, 28, 26, 28, 30, 24, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30],
    ];

    private const NUM_ERROR_CORRECTION_BLOCKS = [
        [-1, 1, 1, 1, 1, 1, 2, 2, 2, 2, 4, 4, 4, 4, 4, 6, 6, 6, 6, 7, 8, 8, 9, 9, 10, 12, 12, 12, 13, 14, 15, 16, 17, 18, 19, 19, 20, 21, 22, 24, 25],
        [-1, 1, 1, 1, 2, 2, 4, 4, 4, 5, 5, 5, 8, 9, 9, 10, 10, 11, 13, 14, 16, 17, 17, 18, 20, 21, 23, 25, 26, 28, 29, 31, 33, 35, 37, 38, 40, 43, 45, 47, 49],
        [-1, 1, 1, 2, 2, 4, 4, 6, 6, 8, 8, 8, 10, 12, 16, 12, 17, 16, 18, 21, 20, 23, 23, 25, 27, 29, 34, 34, 35, 38, 40, 43, 45, 48, 51, 53, 56, 59, 62, 65, 68],
        [-1, 1, 1, 2, 4, 4, 4, 5, 6, 8, 8, 11, 11, 16, 16, 18, 16, 19, 21, 25, 25, 25, 34, 30, 32, 35, 37, 40, 42, 45, 48, 51, 54, 57, 60, 63, 66, 70, 74, 77, 81],
    ];

    private const ALPHANUMERIC_CHARSET = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ $%*+-./:';

    private const HEX_TO_BITS = [
        '0' => '0000', '1' => '0001', '2' => '0010', '3' => '0011',
        '4' => '0100', '5' => '0101', '6' => '0110', '7' => '0111',
        '8' => '1000', '9' => '1001', 'a' => '1010', 'b' => '1011',
        'c' => '1100', 'd' => '1101', 'e' => '1110', 'f' => '1111',
    ];

    private const BITS_TO_HEX = [
        '0000' => '0', '0001' => '1', '0010' => '2', '0011' => '3',
        '0100' => '4', '0101' => '5', '0110' => '6', '0111' => '7',
        '1000' => '8', '1001' => '9', '1010' => 'a', '1011' => 'b',
        '1100' => 'c', '1101' => 'd', '1110' => 'e', '1111' => 'f',
    ];

    private const PENALTY_N1 = 3;

    private const PENALTY_N2 = 3;

    private const PENALTY_N3 = 40;

    private const PENALTY_N4 = 10;

    /** @var array<int, int>|null GF(2^8) antilog table, doubled so that two logs can be added without a modulo. */
    private static ?array $exp = null;

    /** @var array<int, int> GF(2^8) log table. */
    private static array $log = [];

    /** @var array<int, list<int>> Reed-Solomon generator polynomials by degree. */
    private static array $divisors = [];

    /** @var array<int, array{string, string}>|null Mask patterns: [mask] => [row-major, column-major], 12 lines of 12 bytes. */
    private static ?array $maskTiles = null;

    private int $size;

    /** Bytes per line: the modules of one line plus "\n". */
    private int $stride;

    /** Row-major modules: '0' light, '1' dark. */
    private string $rows;

    /** Column-major copy of the same modules. */
    private string $columns;

    /** Row-major: "\x01" where a data module is, "\x00" for function modules and line ends. */
    private string $free;

    /** Column-major copy of $free. */
    private string $freeColumns;

    private function __construct(private readonly int $version, private readonly ErrorCorrection $ecl)
    {
        $this->size = $version * 4 + 17;
        $this->stride = $this->size + 1;
        $this->rows = $this->columns = str_repeat(str_repeat('0', $this->size)."\n", $this->size);
        $this->free = $this->freeColumns = str_repeat(str_repeat("\x01", $this->size)."\x00", $this->size);
    }

    /**
     * Encode text in the smallest version that holds it at the given error correction level.
     *
     * @param  bool  $boost  Raise the error correction level when the chosen version has room for it.
     *
     * @throws DataTooLongException
     */
    public static function encode(string $text, ErrorCorrection $ecl = ErrorCorrection::Medium, bool $boost = true): Matrix
    {
        $segment = self::segment($text);

        for ($version = self::MIN_VERSION; ; $version++) {
            $used = self::totalBits($segment, $version);
            if ($used !== null && $used <= self::numDataCodewords($version, $ecl) * 8) {
                break;
            }
            if ($version >= self::MAX_VERSION) {
                throw new DataTooLongException('The data does not fit in a QR code at error correction level '.$ecl->value.'.');
            }
        }

        if ($boost) {
            foreach ([ErrorCorrection::Medium, ErrorCorrection::Quartile, ErrorCorrection::High] as $candidate) {
                if ($used <= self::numDataCodewords($version, $candidate) * 8) {
                    $ecl = $candidate;
                }
            }
        }

        $bits = '';
        if ($segment !== null) {
            [$modeBits, $charCountBits, $numChars, $data] = $segment;
            $bits = self::bits($modeBits, 4).self::bits($numChars, $charCountBits[intdiv($version + 7, 17)]).$data;
        }

        // Terminator, byte alignment, then alternating pad bytes up to the capacity.
        $capacity = self::numDataCodewords($version, $ecl) * 8;
        $bits .= str_repeat('0', min(4, $capacity - strlen($bits)));
        $bits .= str_repeat('0', (8 - strlen($bits) % 8) % 8);
        for ($pad = '11101100'; strlen($bits) < $capacity; $pad = $pad === '11101100' ? '00010001' : '11101100') {
            $bits .= $pad;
        }

        /** @var list<int> $dataCodewords */
        $dataCodewords = array_values(unpack('C*', pack('H*', strtr($bits, self::BITS_TO_HEX))) ?: []);

        return (new self($version, $ecl))->build($dataCodewords);
    }

    /**
     * @param  list<int>  $dataCodewords
     */
    private function build(array $dataCodewords): Matrix
    {
        $this->drawFunctionPatterns();
        $this->drawCodewords($this->addEccAndInterleave($dataCodewords));

        $formatModules = $this->formatModules();
        $length = $this->size * $this->stride;

        $best = '';
        $bestMask = -1;
        $minPenalty = PHP_INT_MAX;

        foreach (self::maskTiles() as $mask => [$tile, $tileColumns]) {
            // Flip the data modules the mask selects; function modules and line ends stay as they are.
            $rows = $this->rows ^ ($this->free & $this->tileMask($tile, $length));
            $columns = $this->columns ^ ($this->freeColumns & $this->tileMask($tileColumns, $length));

            $bits = $this->formatBits($mask);
            foreach ($formatModules as [$rowOffset, $columnOffset, $bit]) {
                $rows[$rowOffset] = $columns[$columnOffset] = ($bits >> $bit) & 1 ? '1' : '0';
            }

            $penalty = $this->penalty($rows, $columns);
            if ($penalty < $minPenalty) {
                $minPenalty = $penalty;
                $bestMask = $mask;
                $best = $rows;
            }
        }

        return new Matrix($this->size, explode("\n", rtrim($best, "\n")), $this->version, $this->ecl, $bestMask);
    }

    /*-- Segments --*/

    /**
     * Pick the densest mode that can hold the whole text.
     *
     * @return array{int, array{int, int, int}, int, string}|null Mode indicator, character count widths by version range,
     *                                                           character count and data bits; null for empty text.
     */
    private static function segment(string $text): ?array
    {
        $length = strlen($text);
        if ($length === 0) {
            return null;
        }

        if (preg_match('/\A[0-9]+\z/', $text) === 1) {
            $bits = '';
            foreach (str_split($text, 3) as $digits) {
                $bits .= self::bits((int) $digits, strlen($digits) * 3 + 1);
            }

            return [0x1, [10, 12, 14], $length, $bits];
        }

        if (preg_match('/\A[A-Z0-9 $%*+.\/:-]+\z/', $text) === 1) {
            $bits = '';
            for ($i = 0; $i + 2 <= $length; $i += 2) {
                $pair = strpos(self::ALPHANUMERIC_CHARSET, $text[$i]) * 45 + strpos(self::ALPHANUMERIC_CHARSET, $text[$i + 1]);
                $bits .= self::bits($pair, 11);
            }
            if ($i < $length) {
                $bits .= self::bits((int) strpos(self::ALPHANUMERIC_CHARSET, $text[$i]), 6);
            }

            return [0x2, [9, 11, 13], $length, $bits];
        }

        return [0x4, [8, 16, 16], $length, strtr(bin2hex($text), self::HEX_TO_BITS)];
    }

    /**
     * Bits needed for the segment in a version, or null when its length does not fit the character count field.
     *
     * @param  array{int, array{int, int, int}, int, string}|null  $segment
     */
    private static function totalBits(?array $segment, int $version): ?int
    {
        if ($segment === null) {
            return 0;
        }

        $charCountBits = $segment[1][intdiv($version + 7, 17)];
        if ($segment[2] >= (1 << $charCountBits)) {
            return null;
        }

        return 4 + $charCountBits + strlen($segment[3]);
    }

    private static function bits(int $value, int $length): string
    {
        return str_pad(decbin($value), $length, '0', STR_PAD_LEFT);
    }

    /*-- Function modules --*/

    private function drawFunctionPatterns(): void
    {
        $size = $this->size;

        // Timing patterns.
        for ($i = 0; $i < $size; $i++) {
            $this->setFunctionModule(6, $i, $i % 2 === 0);
            $this->setFunctionModule($i, 6, $i % 2 === 0);
        }

        // Finder patterns with their separators, in three corners.
        $this->drawFinderPattern(3, 3);
        $this->drawFinderPattern($size - 4, 3);
        $this->drawFinderPattern(3, $size - 4);

        // Alignment patterns, except where the finders are.
        $positions = $this->alignmentPatternPositions();
        $last = count($positions) - 1;
        foreach ($positions as $i => $x) {
            foreach ($positions as $j => $y) {
                if (! (($i === 0 && $j === 0) || ($i === 0 && $j === $last) || ($i === $last && $j === 0))) {
                    $this->drawAlignmentPattern($x, $y);
                }
            }
        }

        // Reserve the format modules (real values are written per mask) and draw the version.
        foreach ($this->formatModules() as [$rowOffset]) {
            $this->setFunctionModule($rowOffset % $this->stride, intdiv($rowOffset, $this->stride), false);
        }
        $this->setFunctionModule(8, $size - 8, true);
        $this->drawVersion();
    }

    /**
     * The modules that hold the 15 format bits (two copies).
     *
     * @return list<array{int, int, int}> Row-major offset, column-major offset, bit index.
     */
    private function formatModules(): array
    {
        $size = $this->size;
        $cells = [];

        for ($i = 0; $i <= 5; $i++) {
            $cells[] = [8, $i, $i];
        }
        $cells[] = [8, 7, 6];
        $cells[] = [8, 8, 7];
        $cells[] = [7, 8, 8];
        for ($i = 9; $i < 15; $i++) {
            $cells[] = [14 - $i, 8, $i];
        }
        for ($i = 0; $i < 8; $i++) {
            $cells[] = [$size - 1 - $i, 8, $i];
        }
        for ($i = 8; $i < 15; $i++) {
            $cells[] = [8, $size - 15 + $i, $i];
        }

        $modules = [];
        foreach ($cells as [$x, $y, $bit]) {
            $modules[] = [$y * $this->stride + $x, $x * $this->stride + $y, $bit];
        }

        return $modules;
    }

    /** The 15 format bits: error correction level and mask, with their BCH code, XORed with the format mask. */
    private function formatBits(int $mask): int
    {
        $data = ($this->ecl->formatBits() << 3) | $mask;
        $rem = $data;
        for ($i = 0; $i < 10; $i++) {
            $rem = ($rem << 1) ^ (($rem >> 9) * 0x537);
        }

        return (($data << 10) | $rem) ^ 0x5412;
    }

    private function drawVersion(): void
    {
        if ($this->version < 7) {
            return;
        }

        $rem = $this->version;
        for ($i = 0; $i < 12; $i++) {
            $rem = ($rem << 1) ^ (($rem >> 11) * 0x1F25);
        }
        $bits = ($this->version << 12) | $rem;

        for ($i = 0; $i < 18; $i++) {
            $dark = (($bits >> $i) & 1) === 1;
            $a = $this->size - 11 + $i % 3;
            $b = intdiv($i, 3);
            $this->setFunctionModule($a, $b, $dark);
            $this->setFunctionModule($b, $a, $dark);
        }
    }

    private function drawFinderPattern(int $x, int $y): void
    {
        for ($dy = -4; $dy <= 4; $dy++) {
            for ($dx = -4; $dx <= 4; $dx++) {
                $xx = $x + $dx;
                $yy = $y + $dy;
                if ($xx >= 0 && $xx < $this->size && $yy >= 0 && $yy < $this->size) {
                    $distance = max(abs($dx), abs($dy));
                    $this->setFunctionModule($xx, $yy, $distance !== 2 && $distance !== 4);
                }
            }
        }
    }

    private function drawAlignmentPattern(int $x, int $y): void
    {
        for ($dy = -2; $dy <= 2; $dy++) {
            for ($dx = -2; $dx <= 2; $dx++) {
                $this->setFunctionModule($x + $dx, $y + $dy, max(abs($dx), abs($dy)) !== 1);
            }
        }
    }

    private function setFunctionModule(int $x, int $y, bool $dark): void
    {
        $row = $y * $this->stride + $x;
        $column = $x * $this->stride + $y;
        $this->rows[$row] = $this->columns[$column] = $dark ? '1' : '0';
        $this->free[$row] = $this->freeColumns[$column] = "\x00";
    }

    /**
     * @return list<int>
     */
    private function alignmentPatternPositions(): array
    {
        if ($this->version === 1) {
            return [];
        }

        $count = intdiv($this->version, 7) + 2;
        $step = intdiv($this->version * 8 + $count * 3 + 5, $count * 4 - 4) * 2;
        $positions = [];
        for ($pos = $this->size - 7; count($positions) < $count - 1; $pos -= $step) {
            array_unshift($positions, $pos);
        }
        array_unshift($positions, 6);

        return $positions;
    }

    /*-- Codewords --*/

    /**
     * Split the data into blocks, append the error correction codewords of each and interleave them.
     *
     * @param  list<int>  $data
     * @return list<int>
     */
    private function addEccAndInterleave(array $data): array
    {
        $ordinal = $this->ecl->ordinal();
        $numBlocks = self::NUM_ERROR_CORRECTION_BLOCKS[$ordinal][$this->version];
        $blockEccLength = self::ECC_CODEWORDS_PER_BLOCK[$ordinal][$this->version];
        $rawCodewords = intdiv(self::numRawDataModules($this->version), 8);
        $numShortBlocks = $numBlocks - $rawCodewords % $numBlocks;
        $shortBlockLength = intdiv($rawCodewords, $numBlocks);
        $shortDataLength = $shortBlockLength - $blockEccLength;

        $blocks = [];
        for ($i = 0, $offset = 0; $i < $numBlocks; $i++) {
            $block = array_slice($data, $offset, $shortDataLength + ($i < $numShortBlocks ? 0 : 1));
            $offset += count($block);
            $ecc = self::reedSolomonRemainder($block, $blockEccLength);
            if ($i < $numShortBlocks) {
                $block[] = 0; // placeholder so that every block has the same length
            }
            $blocks[] = array_merge($block, $ecc);
        }

        $result = [];
        for ($i = 0, $blockLength = $shortBlockLength + 1; $i < $blockLength; $i++) {
            foreach ($blocks as $j => $block) {
                // Skip the placeholder of the short blocks.
                if ($i !== $shortDataLength || $j >= $numShortBlocks) {
                    $result[] = $block[$i];
                }
            }
        }

        if (count($result) !== $rawCodewords) {
            throw new RuntimeException('QR encoder: unexpected codeword count.');
        }

        return $result;
    }

    /**
     * Write the codeword bits in the zigzag order, skipping function modules.
     *
     * @param  list<int>  $codewords
     */
    private function drawCodewords(array $codewords): void
    {
        $bits = strtr(bin2hex(pack('C*', ...$codewords)), self::HEX_TO_BITS);
        $total = strlen($bits);
        $size = $this->size;
        $stride = $this->stride;
        $free = $this->free;
        $rows = $this->rows;
        $columns = $this->columns;

        $i = 0;
        for ($right = $size - 1; $right >= 1; $right -= 2) {
            if ($right === 6) {
                $right = 5;
            }
            $upward = (($right + 1) & 2) === 0;
            for ($vert = 0; $vert < $size; $vert++) {
                $y = $upward ? $size - 1 - $vert : $vert;
                for ($x = $right; $x >= $right - 1; $x--) {
                    $offset = $y * $stride + $x;
                    if ($i < $total && $free[$offset] === "\x01") {
                        if ($bits[$i] === '1') {
                            $rows[$offset] = $columns[$x * $stride + $y] = '1';
                        }
                        $i++;
                    }
                }
            }
        }

        if ($i !== $total) {
            throw new RuntimeException('QR encoder: unexpected data module count.');
        }

        $this->rows = $rows;
        $this->columns = $columns;
    }

    /*-- Masking --*/

    /**
     * The eight mask patterns as 12x12 tiles ("\x01" where a module is flipped), which is a whole
     * number of periods of every pattern in both directions.
     *
     * @return array<int, array{string, string}>
     */
    private static function maskTiles(): array
    {
        if (self::$maskTiles !== null) {
            return self::$maskTiles;
        }

        $tiles = [];
        for ($mask = 0; $mask < 8; $mask++) {
            $tile = $transposed = '';
            for ($a = 0; $a < 12; $a++) {
                for ($b = 0; $b < 12; $b++) {
                    $tile .= self::maskFlips($mask, $b, $a) ? "\x01" : "\x00";
                    $transposed .= self::maskFlips($mask, $a, $b) ? "\x01" : "\x00";
                }
            }
            $tiles[$mask] = [$tile, $transposed];
        }

        return self::$maskTiles = $tiles;
    }

    private static function maskFlips(int $mask, int $x, int $y): bool
    {
        return match ($mask) {
            0 => ($x + $y) % 2 === 0,
            1 => $y % 2 === 0,
            2 => $x % 3 === 0,
            3 => ($x + $y) % 3 === 0,
            4 => (intdiv($x, 3) + intdiv($y, 2)) % 2 === 0,
            5 => $x * $y % 2 + $x * $y % 3 === 0,
            6 => ($x * $y % 2 + $x * $y % 3) % 2 === 0,
            7 => (($x + $y) % 2 + $x * $y % 3) % 2 === 0,
        };
    }

    /** Lay a 12x12 tile over the whole symbol, in the same layout as the module strings. */
    private function tileMask(string $tile, int $length): string
    {
        $repeat = intdiv($this->size, 12) + 1;
        $block = '';
        foreach (str_split($tile, 12) as $line) {
            $block .= substr(str_repeat($line, $repeat), 0, $this->size)."\x00";
        }

        return substr(str_repeat($block, $repeat), 0, $length);
    }

    /**
     * Score a masked symbol: lower is easier to scan. Every rule is evaluated with whole-string
     * operations: XOR / OR / AND of the module string with shifted copies of itself.
     */
    private function penalty(string $rows, string $columns): int
    {
        $size = $this->size;
        $stride = $this->stride;
        $lines = $rows.$columns;

        // N1: a run of five or more modules of one color in a line costs 3, plus 1 per extra module.
        // $same has a zero byte where a module equals the next one of its line, so $five / $six have
        // one where five / six equal modules start. A run of length L holds L-4 windows of five and
        // L-5 of six: three times the first count minus twice the second is 3 + (L - 5).
        $same = $lines ^ substr($lines, 1);
        $length = strlen($same) - 4;
        $five = substr($same, 0, $length) | substr($same, 1, $length) | substr($same, 2, $length) | substr($same, 3, $length);
        $six = $five | substr($same, 4, $length);
        $score = self::PENALTY_N1 * substr_count($five, "\x00") - (self::PENALTY_N1 - 1) * substr_count($six, "\x00");

        // N3: finder-like sequences. The scoring assumes light modules around the symbol; joining the
        // lines with the longest light run any sequence can ask for (4n, with 7n <= size) gives every
        // line that border and is too long to be the inside of a sequence spanning two lines.
        $quiet = str_repeat('0', 4 * intdiv($size, 7));
        $score += self::PENALTY_N3 * self::countFinderLike($quiet.str_replace("\n", $quiet, $lines), $size);

        // N2: 2x2 blocks of one color. A zero byte is left where a module equals its right, lower and
        // lower-right neighbours; line ends never match a module.
        $length = $size * $stride - $stride - 1;
        $horizontal = $rows ^ substr($rows, 1);
        $vertical = $rows ^ substr($rows, $stride);
        $blocks = substr($horizontal, 0, $length) | substr($vertical, 0, $length) | substr($horizontal, $stride, $length);
        $score += self::PENALTY_N2 * substr_count($blocks, "\x00");

        // N4: balance of dark and light modules.
        $total = $size * $size;
        $imbalance = abs(substr_count($rows, '1') * 20 - $total * 10);
        $score += self::PENALTY_N4 * (intdiv($imbalance + $total - 1, $total) - 1);

        return $score;
    }

    /**
     * Count finder-like sequences: runs of dark:light:dark:light:dark in the ratio 1:1:3:1:1 for any
     * module width n, with a light run of at least 4n on one side and at least n on the other.
     * A sequence with 4n on both sides counts twice.
     *
     * Works on marker strings: "\x01" at each position where a run of the wanted kind starts. AND
     * keeps the shorter operand's length, so positions too close to the end drop out by themselves.
     *
     * @param  string  $modules  '0' / '1' only.
     */
    private static function countFinderLike(string $modules, int $size): int
    {
        $ones = str_repeat("\x01", strlen($modules));
        $dark = $modules & $ones;
        $light = $dark ^ $ones;
        $three = $dark & substr($dark, 1) & substr($dark, 2);

        // Starts of n dark modules, n light modules and 3n dark modules, grown by one n per round.
        $darkN = $dark;
        $lightN = $light;
        $centre = $three;

        $count = 0;
        for ($n = 1; $n * 7 <= $size; $n++) {
            if ($n > 1) {
                $centre &= substr($three, 3 * $n - 3);
            }
            if (! str_contains($centre, "\x01")) {
                break; // no dark run of 3n, so none of 3(n+1) either
            }
            if ($n > 1) {
                $darkN &= substr($dark, $n - 1);
                $lightN &= substr($light, $n - 1);
            }

            // The five runs are exact because each is bounded by a run of the other color.
            $core = $darkN & substr($lightN, $n) & substr($centre, 2 * $n) & substr($lightN, 5 * $n) & substr($darkN, 6 * $n);
            if (! str_contains($core, "\x01")) {
                continue;
            }

            $pair = $lightN & substr($lightN, $n);
            $wide = $pair & substr($pair, 2 * $n);
            $count += substr_count($wide & substr($core, 4 * $n) & substr($lightN, 11 * $n), "\x01")
                + substr_count($lightN & substr($core, $n) & substr($wide, 8 * $n), "\x01");
        }

        return $count;
    }

    /*-- Capacity --*/

    /** Modules available for data and error correction in a version, after the function patterns. */
    private static function numRawDataModules(int $version): int
    {
        $result = (16 * $version + 128) * $version + 64;
        if ($version >= 2) {
            $numAlign = intdiv($version, 7) + 2;
            $result -= (25 * $numAlign - 10) * $numAlign - 55;
            if ($version >= 7) {
                $result -= 36;
            }
        }

        return $result;
    }

    private static function numDataCodewords(int $version, ErrorCorrection $ecl): int
    {
        return intdiv(self::numRawDataModules($version), 8)
            - self::ECC_CODEWORDS_PER_BLOCK[$ecl->ordinal()][$version] * self::NUM_ERROR_CORRECTION_BLOCKS[$ecl->ordinal()][$version];
    }

    /*-- Reed-Solomon over GF(2^8 / 0x11D) --*/

    private static function initField(): void
    {
        $exp = [];
        $log = [];
        for ($i = 0, $x = 1; $i < 255; $i++) {
            $exp[$i] = $exp[$i + 255] = $x;
            $log[$x] = $i;
            $x <<= 1;
            if ($x & 0x100) {
                $x ^= 0x11D;
            }
        }

        self::$exp = $exp;
        self::$log = $log;
    }

    /**
     * Coefficients of the generator polynomial of the given degree, highest power first, without the leading 1.
     *
     * @return list<int>
     */
    private static function reedSolomonDivisor(int $degree): array
    {
        if (isset(self::$divisors[$degree])) {
            return self::$divisors[$degree];
        }
        if (self::$exp === null) {
            self::initField();
        }
        $exp = self::$exp;
        $log = self::$log;

        // Multiply (x - r^0)(x - r^1)...(x - r^(degree-1)) with r = 2; $i is the log of the current root.
        $result = array_fill(0, $degree, 0);
        $result[$degree - 1] = 1;
        for ($i = 0; $i < $degree; $i++) {
            for ($j = 0; $j < $degree; $j++) {
                if ($result[$j] !== 0) {
                    $result[$j] = $exp[$log[$result[$j]] + $i];
                }
                if ($j + 1 < $degree) {
                    $result[$j] ^= $result[$j + 1];
                }
            }
        }

        return self::$divisors[$degree] = $result;
    }

    /**
     * @param  list<int>  $data
     * @return list<int>
     */
    private static function reedSolomonRemainder(array $data, int $degree): array
    {
        $divisor = self::reedSolomonDivisor($degree);
        $exp = self::$exp;
        $log = self::$log;

        $divisorLogs = [];
        foreach ($divisor as $i => $coefficient) {
            if ($coefficient !== 0) {
                $divisorLogs[$i] = $log[$coefficient];
            }
        }

        $result = array_fill(0, $degree, 0);
        foreach ($data as $byte) {
            $factor = $byte ^ array_shift($result);
            $result[] = 0;
            if ($factor !== 0) {
                $factorLog = $log[$factor];
                foreach ($divisorLogs as $i => $coefficientLog) {
                    $result[$i] ^= $exp[$coefficientLog + $factorLog];
                }
            }
        }

        return $result;
    }
}
