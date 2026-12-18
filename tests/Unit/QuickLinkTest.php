<?php

declare(strict_types=1);

namespace anhtuank7c\VietQR\Tests\Unit;

use anhtuank7c\VietQR\Exceptions\InvalidTransferException;
use anhtuank7c\VietQR\Exceptions\UnsupportedFormatException;
use anhtuank7c\VietQR\Format;
use anhtuank7c\VietQR\QuickLink;
use anhtuank7c\VietQR\Template;
use anhtuank7c\VietQR\Transfer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class QuickLinkTest extends TestCase
{
    public function test_it_uses_the_quick_link_syntax(): void
    {
        $transfer = Transfer::make('970415', '113366668888', '79000', 'Ung Ho Quy Vac Xin', 'QUY VAC XIN PHONG CHONG COVID');

        $this->assertSame(
            'https://img.vietqr.io/image/970415-113366668888-compact.jpg?amount=79000&addInfo=Ung%20Ho%20Quy%20Vac%20Xin&accountName=QUY%20VAC%20XIN%20PHONG%20CHONG%20COVID',
            QuickLink::build($transfer, Template::Compact, Format::Jpg),
        );
    }

    public function test_empty_fields_are_left_out(): void
    {
        $transfer = Transfer::make('970415', '113366668888');

        $this->assertSame('https://img.vietqr.io/image/970415-113366668888-compact2.png', QuickLink::build($transfer));
        $this->assertSame('https://img.vietqr.io/image/970415-113366668888-qr_only.svg', QuickLink::build($transfer, 'qr_only', '.SVG'));
    }

    public function test_text_is_cleaned_before_it_is_put_in_the_url(): void
    {
        $transfer = Transfer::make('970415', '113366668888', 790000, 'đóng quỹ & vắc xin?x=1#y');

        $this->assertSame(
            'https://img.vietqr.io/image/970415-113366668888-print.png?amount=790000&addInfo=dong%20quy%20vac%20xinx1y',
            QuickLink::build($transfer, Template::Print),
        );
    }

    public function test_a_custom_template_and_base_url_are_accepted(): void
    {
        $transfer = Transfer::make('970415', '113366668888');

        $this->assertSame('https://qr.example.test/img/970415-113366668888-5X9KJAO.png', QuickLink::build($transfer, '5X9KJAO', 'png', 'https://qr.example.test/img/'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidTemplates(): iterable
    {
        yield 'empty' => [''];
        yield 'path' => ['../../admin'];
        yield 'query' => ['compact?x=1'];
        yield 'extension' => ['compact.svg'];
        yield 'hyphen' => ['my-template'];
        yield 'space' => ['my template'];
        yield 'trailing line break' => ["compact\n"];
        yield 'too long' => [str_repeat('a', 51)];
    }

    #[DataProvider('invalidTemplates')]
    public function test_a_template_that_could_alter_the_url_is_rejected(string $template): void
    {
        $this->expectException(InvalidTransferException::class);
        QuickLink::build(Transfer::make('970415', '113366668888'), $template);
    }

    public function test_an_unknown_format_is_rejected(): void
    {
        $this->expectException(UnsupportedFormatException::class);
        QuickLink::build(Transfer::make('970415', '113366668888'), Template::Compact, 'gif');
    }
}
