<?php

declare(strict_types=1);

namespace anhtuank7c\VietQR;

use anhtuank7c\VietQR\Banks\Bank;
use anhtuank7c\VietQR\Contracts\BankRepository;

/**
 * Entry point of the package, behind the VietQr facade.
 */
final class VietQr
{
    /**
     * @param  array<string, mixed>  $config  The "vietqr" configuration.
     */
    public function __construct(private readonly BankRepository $banks, private readonly array $config = [])
    {
    }

    /**
     * Start describing a transfer. Bank and account default to config vietqr.account.
     *
     * @param  string|null  $bank  A 6-digit BIN, a bank code or a short name.
     */
    public function make(?string $bank = null, ?string $account = null): PendingTransfer
    {
        $pending = new PendingTransfer($this->banks, $this->config);

        if ($bank !== null) {
            $pending->bank($bank);
        }
        if ($account !== null) {
            $pending->account($account);
        }

        return $pending;
    }

    /**
     * @return list<Bank>
     */
    public function banks(): array
    {
        return $this->banks->all();
    }

    /**
     * Find a bank by BIN, code or short name.
     */
    public function findBank(string $key): ?Bank
    {
        return $this->banks->find($key);
    }

    /**
     * The image templates Quick Links can use.
     *
     * @return list<Template>
     */
    public function templates(): array
    {
        return Template::cases();
    }
}
