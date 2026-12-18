<?php

declare(strict_types=1);

namespace anhtuank7c\VietQR;

use anhtuank7c\VietQR\Exceptions\InvalidTransferException;
use anhtuank7c\VietQR\Support\Text;

/**
 * A validated, normalized transfer request: everything a VietQR code says.
 */
final class Transfer
{
    /** Longest description a payload field can hold (field 62 carries a 4-character sub-field header). */
    public const MEMO_HARD_LIMIT = 95;

    public const ACCOUNT_NAME_MAX_LENGTH = 50;

    private ?string $payload = null;

    private function __construct(
        /** 6-digit bank identification number. */
        public readonly string $bin,
        public readonly string $accountNumber,
        /** Whole dong as digits without leading zeros; null when the payer types the amount. */
        public readonly ?string $amount,
        /** Unaccented description, '' for none. */
        public readonly string $memo,
        /** Unaccented upper-case holder name; not part of the QR payload. */
        public readonly ?string $accountName,
    ) {
    }

    /**
     * @param  int|string|null  $amount  Whole dong. null, '' and 0 mean no fixed amount.
     * @param  int  $memoMaxLength  Longest accepted description after cleaning (capped at 95).
     *
     * @throws InvalidTransferException
     */
    public static function make(
        string $bin,
        string $accountNumber,
        int|string|null $amount = null,
        ?string $memo = null,
        ?string $accountName = null,
        int $memoMaxLength = 50,
    ): self {
        // \A and \z: unlike ^ and $, they do not accept a trailing line break.
        if (preg_match('/\A[0-9]{6}\z/', $bin) !== 1) {
            throw InvalidTransferException::invalidBin();
        }

        if ($accountNumber === '') {
            throw InvalidTransferException::missingAccount();
        }
        if (preg_match('/\A[A-Za-z0-9]{3,25}\z/', $accountNumber) !== 1) {
            throw InvalidTransferException::invalidAccount();
        }

        $memo = $memo === null ? '' : Text::memo($memo);
        $memoMaxLength = max(0, min(self::MEMO_HARD_LIMIT, $memoMaxLength));
        if (strlen($memo) > $memoMaxLength) {
            // Cutting a description short could drop the order code a payment is matched by.
            throw InvalidTransferException::memoTooLong($memoMaxLength);
        }

        if ($accountName !== null) {
            $accountName = Text::accountName($accountName);
            if (strlen($accountName) > self::ACCOUNT_NAME_MAX_LENGTH) {
                throw InvalidTransferException::accountNameTooLong(self::ACCOUNT_NAME_MAX_LENGTH);
            }
            $accountName = $accountName === '' ? null : $accountName;
        }

        return new self($bin, $accountNumber, self::normalizeAmount($amount), $memo, $accountName);
    }

    public function hasAmount(): bool
    {
        return $this->amount !== null;
    }

    /**
     * The text a VietQR code encodes.
     */
    public function payload(): string
    {
        return $this->payload ??= Payload::build($this->bin, $this->accountNumber, $this->amount, $this->memo);
    }

    private static function normalizeAmount(int|string|null $amount): ?string
    {
        if ($amount === null) {
            return null;
        }

        if (is_int($amount)) {
            if ($amount < 0) {
                throw InvalidTransferException::invalidAmount();
            }
            $amount = (string) $amount;
        } else {
            $amount = trim($amount);
            if ($amount === '') {
                return null;
            }
        }

        // Digits only: no sign, separators, decimals or exponent.
        if (preg_match('/\A[0-9]{1,13}\z/', $amount) !== 1) {
            throw InvalidTransferException::invalidAmount();
        }

        $amount = ltrim($amount, '0');

        return $amount === '' ? null : $amount;
    }
}
