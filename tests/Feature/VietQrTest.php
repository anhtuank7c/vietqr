<?php

declare(strict_types=1);

namespace anhtuank7c\VietQR\Tests\Feature;

use anhtuank7c\VietQR\Banks\SnapshotBankRepository;
use anhtuank7c\VietQR\Contracts\BankRepository;
use anhtuank7c\VietQR\Exceptions\InvalidTransferException;
use anhtuank7c\VietQR\Exceptions\UnsupportedFormatException;
use anhtuank7c\VietQR\Facades\VietQr;
use anhtuank7c\VietQR\Format;
use anhtuank7c\VietQR\PendingTransfer;
use anhtuank7c\VietQR\Qr\ErrorCorrection;
use anhtuank7c\VietQR\Template;
use anhtuank7c\VietQR\Tests\TestCase;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;

class VietQrTest extends TestCase
{
    private const STATIC_VCB = '00020101021138570010A00000072701270006970436011300110022998810208QRIBFTTA53037045802VN63047B43';

    protected function defineEnvironment($app): void
    {
        $app['config']->set('vietqr.account', [
            'bank' => 'VCB',
            'number' => '0011002299881',
            'name' => 'Nguyễn Văn A',
        ]);
    }

    public function test_the_facade_builds_a_payload(): void
    {
        $payload = VietQr::make('vietinbank', '113366668888')->amount(790000)->memo('dong qop quy vac xin')->payload();

        $this->assertSame('00020101021238560010A0000007270126000697041501121133666688880208QRIBFTTA530370454067900005802VN62240820dong qop quy vac xin6304528C', $payload);
    }

    public function test_bank_and_account_default_to_the_configuration(): void
    {
        $transfer = VietQr::make()->transfer();

        $this->assertSame(self::STATIC_VCB, $transfer->payload());
        $this->assertSame('NGUYEN VAN A', $transfer->accountName);
        $this->assertSame(self::STATIC_VCB, app('vietqr')->make()->payload());
    }

    public function test_a_bin_outside_the_bank_list_still_works(): void
    {
        $this->assertStringContainsString('0006123456', VietQr::make('123456', '000111222')->payload());
    }

    public function test_generating_makes_no_http_request(): void
    {
        Http::fake();

        VietQr::make('Vietcombank', '0011002299881')->amount(1000)->generate()->png();
        VietQr::banks();

        Http::assertNothingSent();
        $this->assertInstanceOf(SnapshotBankRepository::class, app(BankRepository::class));
    }

    public function test_missing_details_are_reported_by_field(): void
    {
        config()->set('vietqr.account', ['bank' => null, 'number' => '', 'name' => null]);

        $field = static function (callable $callback): string {
            try {
                $callback();
            } catch (InvalidTransferException $e) {
                return $e->field;
            }

            return 'no exception';
        };

        $this->assertSame('account', $field(fn () => VietQr::make('VCB')->payload()));
        $this->assertSame('bank', $field(fn () => VietQr::make(account: '0011002299881')->payload()));
        $this->assertSame('bank', $field(fn () => VietQr::make('  ', '0011002299881')->payload()));
        $this->assertSame('bank', $field(fn () => VietQr::make('Ngan hang khong ton tai', '0011002299881')->payload()));
        $this->assertSame('memo', $field(fn () => VietQr::make('VCB', '0011002299881')->memo(str_repeat('a', 51))->payload()));
        $this->assertSame('amount', $field(fn () => VietQr::make('VCB', '0011002299881')->amount('1.5')->payload()));
    }

    public function test_the_memo_limit_is_configurable(): void
    {
        config()->set('vietqr.memo_max_length', 60);

        $this->assertSame(60, strlen(VietQr::make()->memo(str_repeat('a', 60))->transfer()->memo));
    }

    public function test_a_code_renders_in_every_format(): void
    {
        $qr = VietQr::make()->amount(150000)->memo('DH1024')->generate();

        $this->assertStringStartsWith('<svg xmlns="http://www.w3.org/2000/svg" width="480" height="480"', $qr->svg());
        $this->assertSame($qr->svg(), $qr->render());
        $this->assertSame($qr->svg(), $qr->toHtml());
        $this->assertStringStartsWith("\x89PNG\r\n\x1a\n", $qr->png());
        $this->assertSame($qr->png(), $qr->render('png'));
        $this->assertSame($qr->png(), $qr->format(Format::Png)->render());
        $this->assertSame('data:image/svg+xml;base64,'.base64_encode($qr->svg()), $qr->dataUri());
        $this->assertSame('data:image/png;base64,'.base64_encode($qr->png()), $qr->dataUri('.PNG'));
        $this->assertSame($qr->transfer()->payload(), $qr->payload());

        if (function_exists('imagejpeg')) {
            $this->assertStringStartsWith("\xFF\xD8\xFF", $qr->jpg());
            $this->assertStringStartsWith('data:image/jpeg;base64,', $qr->dataUri('jpeg'));
        }

        $this->expectException(UnsupportedFormatException::class);
        $qr->render('gif');
    }

    public function test_size_and_margin_are_clamped_and_do_not_change_the_original(): void
    {
        $qr = VietQr::make()->generate();
        $modules = $qr->matrix()->size;

        $this->assertStringContainsString('width="2048" height="2048"', $qr->size(1_000_000)->svg());
        $this->assertStringContainsString('width="64" height="64"', $qr->size(-5)->svg());
        $this->assertStringContainsString('viewBox="0 0 '.($modules + 32).' '.($modules + 32).'"', $qr->margin(999)->svg());
        $this->assertStringContainsString('viewBox="0 0 '.$modules.' '.$modules.'"', $qr->margin(-1)->svg());
        $this->assertStringContainsString('width="480" height="480" viewBox="0 0 '.($modules + 8).' '.($modules + 8).'"', $qr->svg());

        // Raster images use a whole number of pixels per module, as close to the size as possible.
        ['width' => $width, 'height' => $height] = unpack('Nwidth/Nheight', $qr->size(300)->png(), 16);
        $this->assertSame($width, $height);
        $this->assertSame(0, $width % ($modules + 8));
        $this->assertEqualsWithDelta(300, $width, ($modules + 8) / 2);

        // The largest image stays cheap to produce.
        ['width' => $largest] = unpack('Nwidth', $qr->size(PHP_INT_MAX)->png(), 16);
        $this->assertLessThanOrEqual(2048 + $modules + 8, $largest);
    }

    public function test_image_defaults_come_from_the_configuration(): void
    {
        config()->set('vietqr.qr', ['format' => 'png', 'size' => 200, 'margin' => 2, 'error_correction' => 'h']);

        $qr = VietQr::make()->generate();

        $this->assertSame($qr->png(), $qr->render());
        $this->assertSame(ErrorCorrection::High, $qr->matrix()->errorCorrection);
        $this->assertStringContainsString('width="200"', $qr->svg());
        $this->assertStringContainsString('viewBox="0 0 '.($qr->matrix()->size + 4).' ', $qr->svg());
    }

    public function test_a_code_is_a_response(): void
    {
        Route::get('/qr.svg', fn () => VietQr::make()->amount(150000)->generate());
        Route::get('/qr.png', fn () => VietQr::make()->amount(150000)->generate()->format('png'));

        $svg = $this->get('/qr.svg')->assertOk();
        $this->assertStringStartsWith('image/svg+xml', (string) $svg->headers->get('Content-Type'));
        $svg->assertHeader('X-Content-Type-Options', 'nosniff');
        $svg->assertHeader('Content-Security-Policy', "default-src 'none'; style-src 'unsafe-inline'; sandbox");
        $this->assertStringStartsWith('<svg ', (string) $svg->getContent());

        $png = $this->get('/qr.png')->assertOk();
        $png->assertHeader('Content-Type', 'image/png');
        $png->assertHeader('X-Content-Type-Options', 'nosniff');
        $png->assertHeaderMissing('Content-Security-Policy');
        $this->assertStringStartsWith("\x89PNG", (string) $png->getContent());
    }

    public function test_a_code_echoes_as_inline_svg_in_blade(): void
    {
        $qr = VietQr::make()->generate();

        $this->assertSame('<div>'.$qr->svg().'</div>', Blade::render('<div>{{ $qr }}</div>', ['qr' => $qr]));
    }

    public function test_the_blade_component_draws_an_image_tag(): void
    {
        $html = Blade::render('<x-vietqr :amount="150000" memo="Đơn hàng DH1024" class="rounded" id="pay" />');
        $expected = VietQr::make()->amount(150000)->memo('Đơn hàng DH1024')->generate();

        $this->assertStringContainsString('src="'.$expected->dataUri().'"', $html);
        $this->assertStringContainsString('width="480" height="480" alt="VietQR"', $html);
        $this->assertStringContainsString('class="rounded"', $html);
        $this->assertStringContainsString('id="pay"', $html);
        $this->assertStringNotContainsString('amount=', $html);
    }

    public function test_the_blade_component_accepts_its_own_account_and_escapes_attributes(): void
    {
        $html = Blade::render(
            '<x-vietqr bank="970415" account="113366668888" amount="79000" :size="240" format="png" :alt="$alt" />',
            ['alt' => '"><script>alert(1)</script>'],
        );
        $expected = VietQr::make('970415', '113366668888')->amount(79000)->generate()->size(240)->format('png');

        $this->assertStringContainsString('src="'.$expected->dataUri().'"', $html);
        $this->assertStringContainsString('width="240" height="240"', $html);
        $this->assertStringContainsString('alt="&quot;&gt;&lt;script&gt;alert(1)&lt;/script&gt;"', $html);
        $this->assertStringNotContainsString('<script>', $html);
    }

    public function test_quick_links_use_the_configured_defaults(): void
    {
        $pending = VietQr::make()->amount(150000)->memo('DH1024');

        $this->assertSame(
            'https://img.vietqr.io/image/970436-0011002299881-compact2.png?amount=150000&addInfo=DH1024&accountName=NGUYEN%20VAN%20A',
            $pending->quickLink(),
        );
        $this->assertSame(
            'https://img.vietqr.io/image/970436-0011002299881-print.jpg?amount=150000&addInfo=DH1024',
            $pending->accountName(null)->quickLink(Template::Print, Format::Jpg),
        );

        config()->set('vietqr.quick_link', ['url' => 'https://img.example.test/image', 'template' => 'qr_only', 'format' => 'svg']);
        $this->app->forgetScopedInstances();
        VietQr::clearResolvedInstances();

        $this->assertSame('https://img.example.test/image/970436-0011002299881-qr_only.svg', VietQr::make()->accountName(null)->quickLink());
    }

    public function test_a_pending_transfer_is_conditionable(): void
    {
        $pending = VietQr::make()
            ->when(true, fn (PendingTransfer $transfer) => $transfer->amount(5000))
            ->unless(true, fn (PendingTransfer $transfer) => $transfer->memo('skipped'));

        $this->assertSame('5000', $pending->transfer()->amount);
        $this->assertSame('', $pending->transfer()->memo);
    }

    public function test_it_lists_banks_and_templates(): void
    {
        $this->assertGreaterThan(50, count(VietQr::banks()));
        $this->assertSame('970436', VietQr::findBank('vietcombank')?->bin);
        $this->assertNull(VietQr::findBank('nope'));
        $this->assertSame(['compact2', 'compact', 'qr_only', 'print', 'loax'], array_map(fn (Template $t) => $t->value, VietQr::templates()));
        $this->assertSame('Compact 2', Template::Compact2->label());
        $this->assertSame('540x640', Template::Compact2->dimensions());
    }

    public function test_the_service_is_shared_within_a_request_and_rebuilt_for_the_next(): void
    {
        $first = app(\anhtuank7c\VietQR\VietQr::class);

        $this->assertSame($first, app('vietqr'));

        $this->app->forgetScopedInstances();

        $this->assertNotSame($first, app('vietqr'));
    }
}
