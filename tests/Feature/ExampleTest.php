<?php

declare(strict_types=1);

namespace anhtuank7c\VietQR\Tests\Feature;

use anhtuank7c\VietQR\Example\ExampleServiceProvider;
use anhtuank7c\VietQR\Rendering\JpegRenderer;
use anhtuank7c\VietQR\Tests\TestCase;
use anhtuank7c\VietQR\VietQrServiceProvider;

/**
 * Keeps the demo in example/ working on every supported Laravel version.
 */
final class ExampleTest extends TestCase
{
    private const PAYLOAD = '00020101021238570010A00000072701270006970436011300110022998810208QRIBFTTA530370454061500005802VN62100806DH1024630482F1';

    private const TRANSFER = ['bank' => '970436', 'account' => '0011002299881', 'amount' => '150000', 'memo' => 'DH1024'];

    protected function getPackageProviders($app): array
    {
        return [VietQrServiceProvider::class, ExampleServiceProvider::class];
    }

    public function test_the_page_opens_with_a_sample_code(): void
    {
        $response = $this->get('/');

        $response->assertOk();
        $response->assertSee('<svg xmlns="http://www.w3.org/2000/svg" width="280" height="280"', false);
        $response->assertSee('src="data:image/png;base64,', false);
        $response->assertSee('Vietcombank (970436)');
        $response->assertSee('https://img.vietqr.io/image/970436-0011002299881-compact2.png', false);
        $response->assertDontSee('role="alert"', false);
    }

    public function test_the_page_draws_the_submitted_transfer(): void
    {
        $response = $this->get('/?'.http_build_query(self::TRANSFER));

        $response->assertOk();
        $response->assertSee(self::PAYLOAD);
        $response->assertSee('qr.png?bank=970436&amp;account=0011002299881&amp;amount=150000&amp;memo=DH1024&amp;download=1', false);
    }

    public function test_a_rejected_field_is_reported_instead_of_failing(): void
    {
        $response = $this->get('/?'.http_build_query(['account' => 'not valid!'] + self::TRANSFER));

        $response->assertOk();
        $response->assertSee('role="alert"', false);
        $response->assertSee('id="account-error"', false);
        $response->assertSee('name="account" value="not valid!"', false);
        $response->assertDontSee('<svg', false);
    }

    public function test_input_that_is_not_text_is_ignored(): void
    {
        $response = $this->get('/?bank[]=970436&account[x]=1');

        $response->assertOk();
        $response->assertSee('id="bank-error"', false);
        $response->assertDontSee('<svg', false);
    }

    public function test_markup_in_the_input_is_escaped(): void
    {
        $response = $this->get('/?'.http_build_query(['memo' => '"><script>alert(1)</script>'] + self::TRANSFER));

        $response->assertOk();
        $response->assertDontSee('<script>alert(1)</script>', false);
        $response->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false);
    }

    public function test_the_image_route_returns_the_code(): void
    {
        $response = $this->get('/qr.png?'.http_build_query(self::TRANSFER));

        $response->assertOk();
        $response->assertHeader('Content-Type', 'image/png');
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeaderMissing('Content-Disposition');
        $this->assertStringStartsWith("\x89PNG\r\n\x1a\n", (string) $response->getContent());

        $svg = $this->get('/qr.svg?size=99999&download=1&'.http_build_query(self::TRANSFER));

        $svg->assertOk();
        $svg->assertHeader('Content-Disposition', 'attachment; filename="vietqr.svg"');
        $this->assertStringContainsString('width="2048"', (string) $svg->getContent());
    }

    public function test_the_image_route_rejects_what_it_cannot_draw(): void
    {
        $this->get('/qr.png?'.http_build_query(['amount' => '12.5'] + self::TRANSFER))->assertStatus(422);
        $this->get('/qr.png')->assertStatus(422);
        $this->get('/qr.gif?'.http_build_query(self::TRANSFER))->assertNotFound();
        $this->get('/qr.jpg?'.http_build_query(self::TRANSFER))->assertStatus(JpegRenderer::isAvailable() ? 200 : 404);
    }
}
