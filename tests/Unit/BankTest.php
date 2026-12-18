<?php

declare(strict_types=1);

namespace anhtuank7c\VietQR\Tests\Unit;

use anhtuank7c\VietQR\Banks\Bank;
use anhtuank7c\VietQR\Banks\SnapshotBankRepository;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class BankTest extends TestCase
{
    public function test_the_snapshot_lists_the_banks(): void
    {
        $banks = (new SnapshotBankRepository)->all();

        $this->assertGreaterThan(50, count($banks));
        $this->assertContainsOnlyInstancesOf(Bank::class, $banks);
        foreach ($banks as $bank) {
            $this->assertMatchesRegularExpression('/\A\d{6}\z/', $bank->bin);
            $this->assertNotSame('', $bank->code);
            $this->assertNotSame('', $bank->shortName);
            $this->assertTrue($bank->logo === null || str_starts_with($bank->logo, 'https://'));
            // Every shipped entry also passes the checks applied to untrusted data.
            $this->assertEquals($bank, Bank::fromArray($bank->toArray()));
        }
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function keys(): iterable
    {
        yield 'bin' => ['970436', '970436'];
        yield 'code' => ['VCB', '970436'];
        yield 'code, lower case' => ['vcb', '970436'];
        yield 'short name' => ['Vietcombank', '970436'];
        yield 'short name, any case' => ['VIETINBANK', '970415'];
        yield 'spaces and hyphens' => [' viet-in bank_ ', '970415'];
        yield 'mbbank' => ['mbbank', '970422'];
        yield 'tcb' => ['tcb', '970407'];
        yield 'wallet' => ['momo', '971025'];
        yield 'code with a branch' => ['IBK - HN', '970455'];
        yield 'code with a branch, compact' => ['ibkhn', '970455'];
    }

    #[DataProvider('keys')]
    public function test_it_finds_a_bank_by_bin_code_or_short_name(string $key, string $bin): void
    {
        $this->assertSame($bin, (new SnapshotBankRepository)->find($key)?->bin);
    }

    public function test_unknown_or_oversized_keys_find_nothing(): void
    {
        $banks = new SnapshotBankRepository;

        $this->assertNull($banks->find(''));
        $this->assertNull($banks->find('no such bank'));
        $this->assertNull($banks->find('000000'));
        $this->assertNull($banks->find(str_repeat('v', 65)));
        $this->assertNull($banks->find("vcb\xFF"));
    }

    public function test_a_bank_serializes_to_an_array(): void
    {
        $bank = (new SnapshotBankRepository)->find('ICB');

        $this->assertNotNull($bank);
        $this->assertSame('970415', $bank->toArray()['bin']);
        $this->assertSame('VietinBank', $bank->toArray()['shortName']);
        $this->assertSame($bank->toArray(), json_decode((string) json_encode($bank), true));
    }

    public function test_untrusted_entries_are_reduced_to_known_shapes(): void
    {
        $bank = Bank::fromArray([
            'id' => '17',
            'name' => "Ngân hàng\x00 <b>Test</b>\n",
            'code' => 'ICB',
            'bin' => '970415',
            'short_name' => 'VietinBank',
            'logo' => 'javascript:alert(1)',
            'isTransfer' => 1,
            'lookupSupported' => 0,
            'swift_code' => 'ICBVVNVX',
            'unexpected' => ['nested' => true],
        ]);

        $this->assertNotNull($bank);
        $this->assertSame(17, $bank->id);
        $this->assertSame('Ngân hàng <b>Test</b>', $bank->name, 'control characters are removed; escaping is the view\'s job');
        $this->assertSame('VietinBank', $bank->shortName);
        $this->assertNull($bank->logo);
        $this->assertTrue($bank->transferSupported);
        $this->assertFalse($bank->lookupSupported);
        $this->assertSame('ICBVVNVX', $bank->swiftCode);
        $this->assertArrayNotHasKey('unexpected', $bank->toArray());
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function unusable(): iterable
    {
        yield 'not an array' => ['VCB'];
        yield 'no bin' => [['code' => 'VCB']];
        yield 'short bin' => [['code' => 'VCB', 'bin' => '97043']];
        yield 'numeric bin' => [['code' => 'VCB', 'bin' => 970436]];
        yield 'bin with line break' => [['code' => 'VCB', 'bin' => "970436\n"]];
        yield 'no code' => [['bin' => '970436']];
        yield 'code with markup' => [['code' => '<script>', 'bin' => '970436']];
        yield 'array code' => [['code' => ['VCB'], 'bin' => '970436']];
        yield 'code with line break' => [['code' => "VCB\n", 'bin' => '970436']];
        yield 'code too long' => [['code' => str_repeat('A', 33), 'bin' => '970436']];
    }

    #[DataProvider('unusable')]
    public function test_unusable_entries_are_dropped(mixed $data): void
    {
        $this->assertNull(Bank::fromArray($data));
    }

    public function test_only_https_logos_are_kept(): void
    {
        $logo = static fn (mixed $url): ?string => Bank::fromArray(['code' => 'VCB', 'bin' => '970436', 'logo' => $url])?->logo;

        $this->assertSame('https://cdn.vietqr.io/img/VCB.png', $logo('https://cdn.vietqr.io/img/VCB.png'));
        $this->assertNull($logo('http://cdn.vietqr.io/img/VCB.png'));
        $this->assertNull($logo('//cdn.vietqr.io/img/VCB.png'));
        $this->assertNull($logo('data:image/svg+xml,<svg onload=alert(1)>'));
        $this->assertNull($logo('https://'));
        $this->assertNull($logo(['https://cdn.vietqr.io/img/VCB.png']));
    }
}
