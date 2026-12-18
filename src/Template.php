<?php

declare(strict_types=1);

namespace anhtuank7c\VietQR;

/**
 * Image templates img.vietqr.io draws for Quick Links (https://www.vietqr.io/qr-dong).
 */
enum Template: string
{
    case Compact2 = 'compact2';
    case Compact = 'compact';
    case QrOnly = 'qr_only';
    case Print = 'print';
    case Loax = 'loax';

    public function label(): string
    {
        return match ($this) {
            self::Compact2 => 'Compact 2',
            self::Compact => 'Compact',
            self::QrOnly => 'QR Only',
            self::Print => 'Print',
            self::Loax => 'Loax',
        };
    }

    /** Image size in pixels, as "WIDTHxHEIGHT". */
    public function dimensions(): string
    {
        return match ($this) {
            self::Compact2 => '540x640',
            self::Compact => '540x540',
            self::QrOnly => '480x480',
            self::Print => '600x776',
            self::Loax => '2583x3719',
        };
    }
}
