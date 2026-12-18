<?php

declare(strict_types=1);

namespace anhtuank7c\VietQR\Banks;

use anhtuank7c\VietQR\Contracts\BankRepository;

/**
 * Keeps a bank list in memory once loaded, with a lookup index built on first search.
 */
abstract class IndexedBankRepository implements BankRepository
{
    /** @var list<Bank>|null */
    private ?array $banks = null;

    /** @var array<string, Bank>|null */
    private ?array $index = null;

    /**
     * @return list<Bank>
     */
    abstract protected function load(): array;

    public function all(): array
    {
        return $this->banks ??= $this->load();
    }

    public function find(string $key): ?Bank
    {
        // No bank identifier is anywhere near this long; do not normalize arbitrary input.
        if ($key === '' || strlen($key) > 64) {
            return null;
        }

        if ($this->index === null) {
            $this->index = [];
            foreach ($this->all() as $bank) {
                foreach ([$bank->bin, $bank->code, $bank->shortName] as $name) {
                    $this->index[self::normalize($name)] = $bank;
                }
            }
        }

        return $this->index[self::normalize($key)] ?? null;
    }

    /**
     * Replace the list held in memory.
     *
     * @param  list<Bank>|null  $banks  null to load again on next use.
     */
    protected function remember(?array $banks): void
    {
        $this->banks = $banks;
        $this->index = null;
    }

    private static function normalize(string $key): string
    {
        return (string) preg_replace('/[\s_-]+/', '', mb_strtolower($key, 'UTF-8'));
    }
}
