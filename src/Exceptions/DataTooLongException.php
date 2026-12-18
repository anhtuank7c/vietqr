<?php

declare(strict_types=1);

namespace anhtuank7c\VietQR\Exceptions;

use LengthException;

/**
 * The text does not fit in the largest QR code.
 */
class DataTooLongException extends LengthException implements VietQrException
{
}
