<?php

declare(strict_types=1);

namespace anhtuank7c\VietQR\Facades;

use Illuminate\Support\Facades\Facade;

/**
 * @method static \anhtuank7c\VietQR\PendingTransfer make(?string $bank = null, ?string $account = null)
 * @method static list<\anhtuank7c\VietQR\Banks\Bank> banks()
 * @method static \anhtuank7c\VietQR\Banks\Bank|null findBank(string $key)
 * @method static list<\anhtuank7c\VietQR\Template> templates()
 *
 * @see \anhtuank7c\VietQR\VietQr
 */
class VietQr extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return \anhtuank7c\VietQR\VietQr::class;
    }
}
