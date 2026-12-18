<?php

declare(strict_types=1);

namespace anhtuank7c\VietQR\Tests\Unit;

use anhtuank7c\VietQR\Exceptions\DataTooLongException;
use anhtuank7c\VietQR\Qr\Encoder;
use anhtuank7c\VietQR\Qr\ErrorCorrection;
use PHPUnit\Framework\TestCase;

class EncoderTest extends TestCase
{
    /**
     * Symbols produced by the encoder embedded in vietqr-node, for numeric, alphanumeric and byte
     * text at every error correction level, from version 1 to 40.
     */
    public function test_it_produces_the_same_symbols_as_the_reference_encoder(): void
    {
        $fixture = self::fixture();
        $this->assertGreaterThan(150, count($fixture['cases']));

        $masks = [];
        foreach ($fixture['cases'] as $i => $case) {
            $matrix = Encoder::encode($case['text'], ErrorCorrection::from($case['ecl']), $case['boost']);
            $label = "case {$i} (version {$case['version']}, level {$case['level']})";

            $this->assertSame($case['version'], $matrix->version, $label);
            $this->assertSame($case['level'], $matrix->errorCorrection->value, $label);
            $this->assertSame($case['mask'], $matrix->mask, $label);
            $this->assertSame($case['version'] * 4 + 17, $matrix->size, $label);
            $this->assertSame($case['sha1'], sha1(implode("\n", $matrix->rows)."\n"), $label);

            $masks[$matrix->mask] = true;
        }

        $this->assertCount(8, $masks, 'the fixture exercises every mask pattern');
    }

    public function test_the_matrix_exposes_its_modules(): void
    {
        $sample = self::fixture()['sample'];
        $matrix = Encoder::encode($sample['text']);

        $this->assertSame($sample['rows'], $matrix->rows);
        $this->assertCount($matrix->size, $matrix->rows);

        // Top-left finder pattern: dark corner, light ring, dark centre.
        $this->assertTrue($matrix->isDark(0, 0));
        $this->assertFalse($matrix->isDark(1, 1));
        $this->assertTrue($matrix->isDark(3, 3));
        $this->assertFalse($matrix->isDark(7, 7));

        // Outside the symbol nothing is dark.
        $this->assertFalse($matrix->isDark(-1, 0));
        $this->assertFalse($matrix->isDark(0, -1));
        $this->assertFalse($matrix->isDark($matrix->size, 0));
        $this->assertFalse($matrix->isDark(0, $matrix->size));
    }

    public function test_the_error_correction_level_is_raised_only_when_asked(): void
    {
        $boosted = Encoder::encode('VIETQR', ErrorCorrection::Low);
        $plain = Encoder::encode('VIETQR', ErrorCorrection::Low, false);

        $this->assertSame(1, $boosted->version);
        $this->assertSame(ErrorCorrection::High, $boosted->errorCorrection);
        $this->assertSame(1, $plain->version);
        $this->assertSame(ErrorCorrection::Low, $plain->errorCorrection);
    }

    public function test_text_beyond_the_largest_symbol_is_refused(): void
    {
        // Version 40 at level L holds 2953 bytes.
        $this->assertSame(40, Encoder::encode(str_repeat('a', 2953), ErrorCorrection::Low)->version);

        $this->expectException(DataTooLongException::class);
        Encoder::encode(str_repeat('a', 2954), ErrorCorrection::Low);
    }

    /**
     * @return array{cases: list<array{text: string, ecl: string, boost: bool, version: int, level: string, mask: int, sha1: string}>, sample: array{text: string, rows: list<string>}}
     */
    private static function fixture(): array
    {
        return json_decode((string) file_get_contents(__DIR__.'/../fixtures/qr-symbols.json'), true, 512, JSON_THROW_ON_ERROR);
    }
}
