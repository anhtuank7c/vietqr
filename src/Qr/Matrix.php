<?php

declare(strict_types=1);

namespace anhtuank7c\VietQR\Qr;

/**
 * An encoded QR symbol, without quiet zone.
 */
final class Matrix
{
    /**
     * @param  int  $size  Modules per side.
     * @param  list<string>  $rows  One string per row, '1' for a dark module and '0' for a light one.
     */
    public function __construct(
        public readonly int $size,
        public readonly array $rows,
        public readonly int $version,
        public readonly ErrorCorrection $errorCorrection,
        public readonly int $mask,
    ) {
    }

    public function isDark(int $x, int $y): bool
    {
        return $x >= 0 && $y >= 0 && $x < $this->size && $y < $this->size && $this->rows[$y][$x] === '1';
    }
}
