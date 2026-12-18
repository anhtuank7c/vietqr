<?php

declare(strict_types=1);

namespace anhtuank7c\VietQR\Tests\Unit;

use anhtuank7c\VietQR\Exceptions\InvalidTransferException;
use anhtuank7c\VietQR\Transfer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class TransferTest extends TestCase
{
    public function test_it_normalizes_its_input(): void
    {
        $transfer = Transfer::make('970415', '113366668888', '0079000', 'Ủng hộ quỹ vắc-xin', 'Quỹ Vắc Xin');

        $this->assertSame('970415', $transfer->bin);
        $this->assertSame('113366668888', $transfer->accountNumber);
        $this->assertSame('79000', $transfer->amount);
        $this->assertSame('Ung ho quy vacxin', $transfer->memo);
        $this->assertSame('QUY VAC XIN', $transfer->accountName);
        $this->assertTrue($transfer->hasAmount());
        $this->assertStringContainsString('540579000', $transfer->payload());
        $this->assertStringContainsString('62210817Ung ho quy vacxin6304', $transfer->payload());
    }

    /**
     * @return iterable<string, array{int|string|null}>
     */
    public static function noAmount(): iterable
    {
        yield 'null' => [null];
        yield 'empty' => [''];
        yield 'spaces' => ['  '];
        yield 'zero' => [0];
        yield 'zero string' => ['000'];
    }

    #[DataProvider('noAmount')]
    public function test_no_amount_gives_a_static_code(int|string|null $amount): void
    {
        $transfer = Transfer::make('970436', '0011002299881', $amount);

        $this->assertNull($transfer->amount);
        $this->assertFalse($transfer->hasAmount());
        $this->assertSame('00020101021138570010A00000072701270006970436011300110022998810208QRIBFTTA53037045802VN63047B43', $transfer->payload());
    }

    /**
     * @return iterable<string, array{int|string}>
     */
    public static function invalidAmounts(): iterable
    {
        yield 'negative' => [-1];
        yield 'negative string' => ['-5000'];
        yield 'decimal' => ['10.5'];
        yield 'thousands separator' => ['10.000'];
        yield 'comma' => ['10,000'];
        yield 'exponent' => ['1e5'];
        yield 'hex' => ['0x1A'];
        yield 'letters' => ['abc'];
        yield 'plus sign' => ['+100'];
        yield 'inner space' => ['1 000'];
        yield 'line break inside' => ["100\n200"];
        yield '14 digits' => ['10000000000000'];
        yield '14 digits int' => [10000000000000];
        yield 'full-width digits' => ['１００'];
    }

    #[DataProvider('invalidAmounts')]
    public function test_it_rejects_amounts_that_are_not_whole_dong(int|string $amount): void
    {
        try {
            Transfer::make('970436', '0011002299881', $amount);
            $this->fail('Expected the amount to be rejected.');
        } catch (InvalidTransferException $e) {
            $this->assertSame('amount', $e->field);
        }
    }

    public function test_it_accepts_the_largest_amount(): void
    {
        $this->assertSame('9999999999999', Transfer::make('970436', '0011002299881', 9999999999999)->amount);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidBins(): iterable
    {
        yield 'empty' => [''];
        yield '5 digits' => ['97041'];
        yield '7 digits' => ['9704150'];
        yield 'letters' => ['97O415'];
        yield 'trailing line break' => ["970415\n"];
        yield 'spaces' => [' 970415'];
    }

    #[DataProvider('invalidBins')]
    public function test_it_rejects_bins_that_are_not_six_digits(string $bin): void
    {
        try {
            Transfer::make($bin, '0011002299881');
            $this->fail('Expected the BIN to be rejected.');
        } catch (InvalidTransferException $e) {
            $this->assertSame('bank', $e->field);
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidAccounts(): iterable
    {
        yield 'empty' => [''];
        yield 'too short' => ['12'];
        yield 'too long' => [str_repeat('1', 26)];
        yield 'space' => ['1234 5678'];
        yield 'hyphen' => ['1234-5678'];
        yield 'trailing line break' => ["12345678\n"];
        yield 'accented' => ['tàikhoản'];
        yield 'payload fragment' => ['12345802VN6304'.str_repeat('0', 20)];
    }

    #[DataProvider('invalidAccounts')]
    public function test_it_rejects_account_numbers_that_are_not_alphanumeric(string $account): void
    {
        try {
            Transfer::make('970436', $account);
            $this->fail('Expected the account number to be rejected.');
        } catch (InvalidTransferException $e) {
            $this->assertSame('account', $e->field);
        }
    }

    public function test_it_accepts_account_aliases(): void
    {
        $this->assertSame('NGUYENVANA', Transfer::make('970422', 'NGUYENVANA')->accountNumber);
        $this->assertSame('123', Transfer::make('970422', '123')->accountNumber);
        $this->assertSame(25, strlen(Transfer::make('970422', str_repeat('9', 25))->accountNumber));
    }

    public function test_a_memo_longer_than_the_limit_is_rejected_not_cut(): void
    {
        $this->assertSame(str_repeat('a', 50), Transfer::make('970436', '0011002299881', memo: str_repeat('a', 50))->memo);

        try {
            Transfer::make('970436', '0011002299881', memo: str_repeat('a', 51));
            $this->fail('Expected the description to be rejected.');
        } catch (InvalidTransferException $e) {
            $this->assertSame('memo', $e->field);
        }
    }

    public function test_the_memo_limit_is_counted_after_cleaning_and_capped_at_95(): void
    {
        // 30 accented letters are 60 bytes before cleaning and 30 characters after.
        $this->assertSame(str_repeat('a', 30), Transfer::make('970436', '0011002299881', memo: str_repeat('á', 30), memoMaxLength: 30)->memo);

        $longest = Transfer::make('970436', '0011002299881', memo: str_repeat('a', 95), memoMaxLength: 500);
        $this->assertStringContainsString('62990895'.str_repeat('a', 95).'6304', $longest->payload());

        $this->expectException(InvalidTransferException::class);
        Transfer::make('970436', '0011002299881', memo: str_repeat('a', 96), memoMaxLength: 500);
    }

    public function test_a_memo_cannot_add_fields_to_the_payload(): void
    {
        $payload = Transfer::make('970436', '0011002299881', 1000, '5406999999 6304ABCD')->payload();

        // The text is carried as the description, behind its own length, and the amount is untouched.
        $this->assertStringContainsString('540410005802VN62230819'.'5406999999 6304ABCD'.'6304', $payload);
        $this->assertSame(1, substr_count($payload, '5802VN'));
    }

    public function test_the_account_name_is_optional_and_limited(): void
    {
        $this->assertNull(Transfer::make('970436', '0011002299881')->accountName);
        $this->assertNull(Transfer::make('970436', '0011002299881', accountName: ' !!! ')->accountName);

        $this->expectException(InvalidTransferException::class);
        Transfer::make('970436', '0011002299881', accountName: str_repeat('A', 51));
    }
}
