<?php

declare(strict_types=1);

namespace anhtuank7c\VietQR\Tests\Unit;

use anhtuank7c\VietQR\Support\Text;
use PHPUnit\Framework\TestCase;

class TextTest extends TestCase
{
    public function test_it_removes_vietnamese_accents(): void
    {
        $this->assertSame('Thanh toan don 42', Text::memo('Thanh toán đơn #42!'));
        $this->assertSame('NGUYEN VAN DUC', Text::accountName('Nguyễn Văn Đức'));
        $this->assertSame(
            'aaaaaaaaaaaaaaaaa eeeeeeeeeee iiiii ooooooooooooooooo uuuuuuuuuuu yyyyy d',
            Text::memo('àáạảãâầấậẩẫăằắặẳẵ èéẹẻẽêềếệểễ ìíịỉĩ òóọỏõôồốộổỗơờớợởỡ ùúụủũưừứựửữ ỳýỵỷỹ đ'),
        );
        $this->assertSame(
            'AAAAAAAAAAAAAAAAA EEEEEEEEEEE IIIII OOOOOOOOOOOOOOOOO UUUUUUUUUUU YYYYY D',
            Text::memo('ÀÁẠẢÃÂẦẤẬẨẪĂẰẮẶẲẴ ÈÉẸẺẼÊỀẾỆỂỄ ÌÍỊỈĨ ÒÓỌỎÕÔỒỐỘỔỖƠỜỚỢỞỠ ÙÚỤỦŨƯỪỨỰỬỮ ỲÝỴỶỸ Đ'),
        );
    }

    public function test_it_handles_decomposed_accents(): void
    {
        // "Việt" typed as base letters followed by combining marks (NFD).
        $this->assertSame('Viet Nam', Text::memo("Vie\u{0323}\u{0302}t Nam"));
    }

    public function test_it_keeps_only_letters_digits_and_single_spaces(): void
    {
        $this->assertSame('DH1024 a b cscript', Text::memo("  DH-1024\t a\n\nb   c|<script>  "));
        $this->assertSame('', Text::memo('!@#$%^&*()'));
        $this->assertSame('', Text::memo(''));
        $this->assertSame('a b', Text::memo("a\u{00A0}b"), 'a non-breaking space separates words');
        $this->assertSame('xin chao', Text::memo('xin chào 你好 🎉'));
    }

    public function test_it_drops_malformed_bytes_instead_of_failing(): void
    {
        $this->assertSame('abcdef', Text::memo("abc\xC3\xFF\x00def"));
    }

    public function test_plain_ascii_is_returned_as_is(): void
    {
        $this->assertSame('Ung Ho Quy Vac Xin', Text::memo('Ung Ho Quy Vac Xin'));
        $this->assertSame('CONG TY 247', Text::accountName('cong ty 247'));
    }
}
