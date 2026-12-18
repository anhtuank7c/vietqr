<?php

declare(strict_types=1);

namespace anhtuank7c\VietQR\Banks;

/**
 * The bank list shipped with the package: no network, no cache.
 */
final class SnapshotBankRepository extends IndexedBankRepository
{
    /** @var list<Bank>|null Shared by every instance of a process; the snapshot never changes. */
    private static ?array $snapshot = null;

    protected function load(): array
    {
        return self::$snapshot ??= array_map(
            static fn (array $row): Bank => new Bank(...$row),
            require __DIR__.'/../../resources/banks.php',
        );
    }
}
