<?php

declare(strict_types=1);

namespace anhtuank7c\VietQR\Qr;

/**
 * QR error correction level: how much of the symbol can be damaged and still scan.
 */
enum ErrorCorrection: string
{
    case Low = 'L';
    case Medium = 'M';
    case Quartile = 'Q';
    case High = 'H';

    /** Index into the capacity tables. */
    public function ordinal(): int
    {
        return match ($this) {
            self::Low => 0,
            self::Medium => 1,
            self::Quartile => 2,
            self::High => 3,
        };
    }

    /** The two bits that identify this level in the format information. */
    public function formatBits(): int
    {
        return match ($this) {
            self::Low => 1,
            self::Medium => 0,
            self::Quartile => 3,
            self::High => 2,
        };
    }
}
