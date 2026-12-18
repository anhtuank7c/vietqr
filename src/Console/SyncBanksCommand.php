<?php

declare(strict_types=1);

namespace anhtuank7c\VietQR\Console;

use anhtuank7c\VietQR\Banks\RemoteBankRepository;
use anhtuank7c\VietQR\Contracts\BankRepository;
use anhtuank7c\VietQR\Exceptions\BankListException;
use Illuminate\Console\Command;

class SyncBanksCommand extends Command
{
    protected $signature = 'vietqr:banks-sync';

    protected $description = 'Fetch the live VietQR bank list and store it in the cache';

    public function handle(BankRepository $banks): int
    {
        if (! $banks instanceof RemoteBankRepository) {
            $this->warn('Nothing to sync: vietqr.banks.source is not "api", so the bundled bank list is used.');

            return self::SUCCESS;
        }

        try {
            $count = count($banks->refresh());
        } catch (BankListException $e) {
            $this->error('Could not fetch the bank list: '.$e->getMessage());

            return self::FAILURE;
        }

        $this->info("Cached {$count} banks.");

        return self::SUCCESS;
    }
}
