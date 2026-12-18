<?php

declare(strict_types=1);

namespace anhtuank7c\VietQR\Tests\Unit;

use anhtuank7c\VietQR\Banks\SnapshotBankRepository;
use anhtuank7c\VietQR\Exceptions\InvalidTransferException;
use anhtuank7c\VietQR\Payload;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PayloadTest extends TestCase
{
    /**
     * Payloads decoded from real api.vietqr.io / img.vietqr.io images (the vietqr-node test vectors).
     *
     * @return iterable<string, array{string, string, ?string, ?string, string}>
     */
    public static function origin(): iterable
    {
        yield 'amount and memo' => ['vietinbank', '113366668888', '790000', 'dong qop quy vac xin', '00020101021238560010A0000007270126000697041501121133666688880208QRIBFTTA530370454067900005802VN62240820dong qop quy vac xin6304528C'];
        yield 'static' => ['vcb', '0011002299881', null, null, '00020101021138570010A00000072701270006970436011300110022998810208QRIBFTTA53037045802VN63047B43'];
        yield 'amount only' => ['mbbank', '0123456789', '10000', null, '00020101021238540010A00000072701240006970422011001234567890208QRIBFTTA53037045405100005802VN630440A9'];
        yield 'acb' => ['acb', '123456789', '150000', 'thanh toan', '00020101021238530010A0000007270123000697041601091234567890208QRIBFTTA530370454061500005802VN62140810thanh toan6304565D'];
        yield 'vcb amount' => ['vcb', '0011002299881', '50000', null, '00020101021238570010A00000072701270006970436011300110022998810208QRIBFTTA53037045405500005802VN63044A1C'];
        yield 'bin' => ['970415', '113366668888', null, null, '00020101021138560010A0000007270126000697041501121133666688880208QRIBFTTA53037045802VN6304F443'];
        yield '13-digit amount' => ['tcb', '1903456789012', '9999999999999', null, '00020101021238570010A00000072701270006970407011319034567890120208QRIBFTTA5303704541399999999999995802VN630485F9'];
        yield 'bidv' => ['bidv', '1234567890123', null, null, '00020101021138570010A00000072701270006970418011312345678901230208QRIBFTTA53037045802VN6304C0A4'];
        yield 'wallet' => ['momo', '0123456789', null, null, '00020101021138540010A00000072701240006971025011001234567890208QRIBFTTA53037045802VN63043846'];
        yield 'short account' => ['vcb', '123', '1', null, '00020101021238470010A0000007270117000697043601031230208QRIBFTTA5303704540115802VN6304B1B3'];
        yield 'one-character account' => ['vcb', '1', null, null, '00020101021138450010A00000072701150006970436010110208QRIBFTTA53037045802VN6304643B'];
    }

    #[DataProvider('origin')]
    public function test_it_matches_payloads_of_the_vietqr_service(string $bank, string $account, ?string $amount, ?string $memo, string $expected): void
    {
        $bin = preg_match('/\A\d{6}\z/', $bank) === 1 ? $bank : (new SnapshotBankRepository)->find($bank)?->bin;

        $this->assertNotNull($bin);
        $this->assertSame($expected, Payload::build($bin, $account, $amount, $memo));
    }

    public function test_crc16_is_ccitt_false(): void
    {
        // The standard check value of CRC-16/CCITT-FALSE.
        $this->assertSame('29B1', Payload::crc16('123456789'));
        $this->assertSame('FFFF', Payload::crc16(''));
    }

    public function test_an_empty_amount_or_memo_is_left_out(): void
    {
        $this->assertSame(Payload::build('970436', '0011002299881'), Payload::build('970436', '0011002299881', '', ''));
    }

    public function test_a_field_holds_at_most_99_characters(): void
    {
        $this->assertSame('0899'.str_repeat('a', 99), Payload::field('08', str_repeat('a', 99)));

        $this->expectException(InvalidTransferException::class);
        Payload::field('08', str_repeat('a', 100));
    }

    /**
     * A value longer than its two-digit length would be read as extra fields by a scanner.
     */
    public function test_a_memo_too_long_for_its_field_is_refused_not_encoded(): void
    {
        $injected = str_repeat('A', 96).'5406999999';

        $this->expectException(InvalidTransferException::class);
        Payload::build('970436', '0011002299881', '1000', $injected);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unencodable(): iterable
    {
        yield 'empty' => [''];
        yield 'accented' => ['chuyển khoản'];
        yield 'line break' => ["abc\n"];
        yield 'control character' => ["abc\x00def"];
        yield 'malformed utf-8' => ["abc\xC3"];
    }

    #[DataProvider('unencodable')]
    public function test_a_field_takes_printable_ascii_only(string $value): void
    {
        $this->expectException(InvalidTransferException::class);
        Payload::field('08', $value);
    }
}
