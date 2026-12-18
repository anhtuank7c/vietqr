<?php

declare(strict_types=1);

namespace anhtuank7c\VietQR;

use anhtuank7c\VietQR\Exceptions\UnsupportedFormatException;

/**
 * Image formats a QR code can be rendered in.
 */
enum Format: string
{
    case Svg = 'svg';
    case Png = 'png';
    case Jpg = 'jpg';

    /**
     * Accepts an enum case or a name such as 'png', 'JPEG' or '.svg'.
     *
     * @throws UnsupportedFormatException
     */
    public static function parse(self|string $format): self
    {
        if ($format instanceof self) {
            return $format;
        }

        return match (strtolower(ltrim(trim($format), '.'))) {
            'svg' => self::Svg,
            'png' => self::Png,
            'jpg', 'jpeg' => self::Jpg,
            default => throw new UnsupportedFormatException('Unsupported image format: use svg, png or jpg.'),
        };
    }

    public function mimeType(): string
    {
        return match ($this) {
            self::Svg => 'image/svg+xml',
            self::Png => 'image/png',
            self::Jpg => 'image/jpeg',
        };
    }
}
