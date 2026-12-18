<?php

declare(strict_types=1);

namespace anhtuank7c\VietQR\Banks;

use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;

/**
 * @implements Arrayable<string, mixed>
 */
final class Bank implements Arrayable, JsonSerializable
{
    public function __construct(
        public readonly int $id,
        public readonly string $name,
        /** Short code, e.g. "VCB". */
        public readonly string $code,
        /** 6-digit bank identification number, e.g. "970436". */
        public readonly string $bin,
        public readonly string $shortName,
        /** https URL of the logo, if any. */
        public readonly ?string $logo = null,
        /** Whether the bank can receive NAPAS 247 transfers by QR. */
        public readonly bool $transferSupported = false,
        public readonly bool $lookupSupported = false,
        public readonly ?string $swiftCode = null,
    ) {
    }

    /**
     * Build a bank from data that is not trusted (an API response, a shared cache): fields are
     * checked and reduced to known shapes, and null is returned when the entry is unusable.
     * Accepts both this class's array form and the api.vietqr.io field names.
     *
     * @param  mixed  $data
     */
    public static function fromArray($data): ?self
    {
        if (! is_array($data)) {
            return null;
        }

        $bin = $data['bin'] ?? null;
        $code = $data['code'] ?? null;
        // Codes are mostly letters ("VCB") but a few carry a branch: "BNP HN", "IBK - HCM".
        if (! is_string($bin) || preg_match('/\A[0-9]{6}\z/', $bin) !== 1
            || ! is_string($code) || preg_match('/\A[A-Za-z0-9][A-Za-z0-9 ._-]{0,31}\z/', $code) !== 1) {
            return null;
        }

        $name = self::text($data['name'] ?? null);
        $shortName = self::text($data['shortName'] ?? $data['short_name'] ?? null);
        $swiftCode = $data['swiftCode'] ?? $data['swift_code'] ?? null;
        $logo = $data['logo'] ?? null;

        return new self(
            id: is_numeric($data['id'] ?? null) ? (int) $data['id'] : 0,
            name: $name !== '' ? $name : $code,
            code: $code,
            bin: $bin,
            shortName: $shortName !== '' ? $shortName : $code,
            // Only https: a logo URL ends up in src attributes.
            logo: is_string($logo) && strlen($logo) <= 2048 && str_starts_with($logo, 'https://')
                && filter_var($logo, FILTER_VALIDATE_URL) !== false ? $logo : null,
            transferSupported: (bool) ($data['transferSupported'] ?? $data['isTransfer'] ?? false),
            lookupSupported: (bool) ($data['lookupSupported'] ?? false),
            swiftCode: is_string($swiftCode) && preg_match('/\A[A-Za-z0-9]{8,11}\z/', $swiftCode) === 1 ? $swiftCode : null,
        );
    }

    /**
     * @return array{id: int, name: string, code: string, bin: string, shortName: string, logo: ?string, transferSupported: bool, lookupSupported: bool, swiftCode: ?string}
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'code' => $this->code,
            'bin' => $this->bin,
            'shortName' => $this->shortName,
            'logo' => $this->logo,
            'transferSupported' => $this->transferSupported,
            'lookupSupported' => $this->lookupSupported,
            'swiftCode' => $this->swiftCode,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    /** A display string: valid UTF-8, control characters and repeated spaces reduced to one space, at most 255 characters. */
    private static function text(mixed $value): string
    {
        if (! is_string($value) || ! mb_check_encoding($value, 'UTF-8')) {
            return '';
        }

        return mb_substr(trim((string) preg_replace('/[\x00-\x1F\x7F ]+/', ' ', $value)), 0, 255, 'UTF-8');
    }
}
