<?php

declare(strict_types=1);

namespace anhtuank7c\VietQR\Support;

/**
 * Reduces free text to what a VietQR payload can carry: unaccented letters, digits and single spaces.
 * Works on bytes, so malformed UTF-8 is dropped instead of raising an error.
 */
final class Text
{
    private const VIETNAMESE = [
        'a' => 'àáạảãâầấậẩẫăằắặẳẵ',
        'e' => 'èéẹẻẽêềếệểễ',
        'i' => 'ìíịỉĩ',
        'o' => 'òóọỏõôồốộổỗơờớợởỡ',
        'u' => 'ùúụủũưừứựửữ',
        'y' => 'ỳýỵỷỹ',
        'd' => 'đ',
        'A' => 'ÀÁẠẢÃÂẦẤẬẨẪĂẰẮẶẲẴ',
        'E' => 'ÈÉẸẺẼÊỀẾỆỂỄ',
        'I' => 'ÌÍỊỈĨ',
        'O' => 'ÒÓỌỎÕÔỒỐỘỔỖƠỜỚỢỞỠ',
        'U' => 'ÙÚỤỦŨƯỪỨỰỬỮ',
        'Y' => 'ỲÝỴỶỸ',
        'D' => 'Đ',
    ];

    /** @var array<string, string>|null */
    private static ?array $map = null;

    /**
     * Transfer description: accents removed, everything but letters, digits and spaces dropped.
     */
    public static function memo(string $value): string
    {
        return self::clean($value);
    }

    /**
     * Account holder name, as banks print it: unaccented and upper case.
     */
    public static function accountName(string $value): string
    {
        return strtoupper(self::clean($value));
    }

    private static function clean(string $value): string
    {
        // Only text with bytes outside printable ASCII needs the accent table.
        if (preg_match('/[^\x20-\x7E]/', $value) === 1) {
            $value = strtr($value, self::$map ??= self::buildMap());
            // Whitespace becomes a space; what is still not ASCII (decomposed accents, other scripts,
            // control characters, malformed bytes) is removed below.
            $value = (string) preg_replace('/\s+/', ' ', $value);
        }

        $value = (string) preg_replace('/[^A-Za-z0-9 ]+/', '', $value);

        return trim((string) preg_replace('/ {2,}/', ' ', $value));
    }

    /**
     * @return array<string, string>
     */
    private static function buildMap(): array
    {
        // A non-breaking space still separates words.
        $map = ["\u{00A0}" => ' '];
        foreach (self::VIETNAMESE as $ascii => $letters) {
            foreach (mb_str_split($letters, 1, 'UTF-8') as $letter) {
                $map[$letter] = $ascii;
            }
        }

        return $map;
    }
}
