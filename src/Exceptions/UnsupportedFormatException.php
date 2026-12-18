<?php

declare(strict_types=1);

namespace anhtuank7c\VietQR\Exceptions;

use RuntimeException;

/**
 * The image format is unknown, or this PHP build cannot produce it.
 */
class UnsupportedFormatException extends RuntimeException implements VietQrException
{
}
