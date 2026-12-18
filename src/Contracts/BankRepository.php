<?php

declare(strict_types=1);

namespace anhtuank7c\VietQR\Contracts;

use anhtuank7c\VietQR\Banks\Bank;

interface BankRepository
{
    /**
     * @return list<Bank>
     */
    public function all(): array;

    /**
     * Find a bank by BIN, code or short name ("970436", "VCB", "vietcombank").
     * Case, spaces, hyphens and underscores are ignored.
     */
    public function find(string $key): ?Bank;
}
