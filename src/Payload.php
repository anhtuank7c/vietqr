<?php

declare(strict_types=1);

namespace anhtuank7c\VietQR;

use anhtuank7c\VietQR\Exceptions\InvalidTransferException;

/**
 * Builds the EMVCo merchant-presented QR string for a NAPAS 247 transfer to a bank account.
 *
 * This class only guarantees a well-formed string; {@see Transfer} decides what is an acceptable
 * bank, account, amount and description.
 */
final class Payload
{
    /** NAPAS application identifier. */
    public const NAPAS_GUID = 'A000000727';

    /** NAPAS service code: instant transfer to an account. */
    public const SERVICE_TO_ACCOUNT = 'QRIBFTTA';

    /** ISO 4217 numeric code of the Vietnamese dong. */
    public const CURRENCY_VND = '704';

    public const COUNTRY = 'VN';

    /**
     * @param  string  $bin  Acquirer / beneficiary bank identifier.
     * @param  string|null  $amount  Digits; null or '' for a QR without a fixed amount.
     * @param  string|null  $memo  Transfer description; null or '' for none.
     *
     * @throws InvalidTransferException when a value cannot be encoded.
     */
    public static function build(string $bin, string $accountNumber, ?string $amount = null, ?string $memo = null): string
    {
        $hasAmount = $amount !== null && $amount !== '';

        $payload = self::field('00', '01')
            // Point of initiation: 12 = dynamic (amount fixed), 11 = static.
            .self::field('01', $hasAmount ? '12' : '11')
            .self::field('38',
                self::field('00', self::NAPAS_GUID)
                .self::field('01', self::field('00', $bin).self::field('01', $accountNumber))
                .self::field('02', self::SERVICE_TO_ACCOUNT))
            .self::field('53', self::CURRENCY_VND)
            .($hasAmount ? self::field('54', $amount) : '')
            .self::field('58', self::COUNTRY)
            .($memo !== null && $memo !== '' ? self::field('62', self::field('08', $memo)) : '')
            .'6304';

        return $payload.self::crc16($payload);
    }

    /**
     * One ID-length-value field. The length has two digits, so a longer value would shift every
     * field after it; such a value is refused rather than encoded.
     *
     * @throws InvalidTransferException
     */
    public static function field(string $id, string $value): string
    {
        $length = strlen($value);
        if ($length < 1 || $length > 99 || preg_match('/[^\x20-\x7E]/', $value) === 1) {
            throw InvalidTransferException::invalidPayloadValue($id);
        }

        return $id.($length < 10 ? '0' : '').$length.$value;
    }

    /**
     * CRC-16/CCITT-FALSE (polynomial 0x1021, initial value 0xFFFF) as four upper-case hex digits.
     */
    public static function crc16(string $data): string
    {
        $crc = 0xFFFF;
        for ($i = 0, $length = strlen($data); $i < $length; $i++) {
            $crc ^= ord($data[$i]) << 8;
            for ($bit = 0; $bit < 8; $bit++) {
                $crc = ($crc & 0x8000) !== 0 ? (($crc << 1) ^ 0x1021) & 0xFFFF : ($crc << 1) & 0xFFFF;
            }
        }

        return sprintf('%04X', $crc);
    }
}
