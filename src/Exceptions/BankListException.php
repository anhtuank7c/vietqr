<?php

declare(strict_types=1);

namespace anhtuank7c\VietQR\Exceptions;

use RuntimeException;

/**
 * The live bank list could not be fetched or was not in the expected shape.
 */
class BankListException extends RuntimeException implements VietQrException
{
}
