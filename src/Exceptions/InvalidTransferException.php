<?php

declare(strict_types=1);

namespace anhtuank7c\VietQR\Exceptions;

use InvalidArgumentException;

/**
 * A transfer detail is missing or not acceptable. Messages never repeat the rejected value,
 * so they are safe to show or log.
 */
class InvalidTransferException extends InvalidArgumentException implements VietQrException
{
    /**
     * @param  string  $field  One of: bank, account, amount, memo, accountName, template, payload.
     */
    public function __construct(public readonly string $field, string $message)
    {
        parent::__construct($message);
    }

    public static function missingBank(): self
    {
        return new self('bank', 'The bank is missing: set it with bank() or in config vietqr.account.bank.');
    }

    public static function unknownBank(): self
    {
        return new self('bank', 'The bank is not a 6-digit BIN and matches no bank code or short name.');
    }

    public static function invalidBin(): self
    {
        return new self('bank', 'The bank BIN must be exactly 6 digits.');
    }

    public static function missingAccount(): self
    {
        return new self('account', 'The account number is missing: set it with account() or in config vietqr.account.number.');
    }

    public static function invalidAccount(): self
    {
        return new self('account', 'The account number must be 3 to 25 letters or digits.');
    }

    public static function invalidAmount(): self
    {
        return new self('amount', 'The amount must be a whole number of dong with at most 13 digits.');
    }

    public static function memoTooLong(int $max): self
    {
        return new self('memo', "The transfer description is longer than {$max} characters after unsupported characters are removed.");
    }

    public static function accountNameTooLong(int $max): self
    {
        return new self('accountName', "The account name is longer than {$max} characters.");
    }

    public static function invalidTemplate(): self
    {
        return new self('template', 'The template must be 1 to 50 letters, digits or underscores.');
    }

    public static function invalidPayloadValue(string $id): self
    {
        return new self('payload', "Payload field {$id} must be 1 to 99 printable ASCII characters.");
    }
}
