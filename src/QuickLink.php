<?php

declare(strict_types=1);

namespace anhtuank7c\VietQR;

use anhtuank7c\VietQR\Exceptions\InvalidTransferException;
use anhtuank7c\VietQR\Exceptions\UnsupportedFormatException;

/**
 * Builds img.vietqr.io Quick Links: URLs of template images (bank logo, account name, amount)
 * that the VietQR service draws. Building a link makes no request; whoever loads the image does,
 * which tells that service the account, amount and description.
 */
final class QuickLink
{
    public const BASE_URL = 'https://img.vietqr.io/image';

    /**
     * @param  Template|string  $template  A built-in template or the id of a custom one.
     *
     * @throws InvalidTransferException
     * @throws UnsupportedFormatException
     */
    public static function build(
        Transfer $transfer,
        Template|string $template = Template::Compact2,
        Format|string $format = Format::Png,
        string $baseUrl = self::BASE_URL,
    ): string {
        $template = $template instanceof Template ? $template->value : $template;
        if (preg_match('/\A[A-Za-z0-9_]{1,50}\z/', $template) !== 1) {
            throw InvalidTransferException::invalidTemplate();
        }

        // The BIN and account number are already limited to letters and digits.
        $path = $transfer->bin.'-'.$transfer->accountNumber.'-'.$template.'.'.Format::parse($format)->value;

        $query = http_build_query(array_filter([
            'amount' => $transfer->amount,
            'addInfo' => $transfer->memo,
            'accountName' => $transfer->accountName,
        ], static fn (?string $value): bool => $value !== null && $value !== ''), '', '&', PHP_QUERY_RFC3986);

        return rtrim($baseUrl, '/').'/'.$path.($query === '' ? '' : '?'.$query);
    }
}
