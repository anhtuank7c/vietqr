<?php

declare(strict_types=1);

namespace anhtuank7c\VietQR\Tests\Feature;

use anhtuank7c\VietQR\Banks\RemoteBankRepository;
use anhtuank7c\VietQR\Banks\SnapshotBankRepository;
use anhtuank7c\VietQR\Contracts\BankRepository;
use anhtuank7c\VietQR\Exceptions\BankListException;
use anhtuank7c\VietQR\Facades\VietQr;
use anhtuank7c\VietQR\Tests\TestCase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class RemoteBankRepositoryTest extends TestCase
{
    private const NEW_BANK = ['id' => 900, 'name' => 'Ngân hàng Mới', 'code' => 'NEW', 'bin' => '999999', 'shortName' => 'NewBank', 'logo' => 'https://cdn.vietqr.io/img/NEW.png', 'transferSupported' => 1, 'lookupSupported' => 1, 'short_name' => 'NewBank', 'support' => 3, 'isTransfer' => 1, 'swift_code' => null];

    private const ICB = ['id' => 17, 'name' => 'Ngân hàng TMCP Công thương Việt Nam', 'code' => 'ICB', 'bin' => '970415', 'shortName' => 'VietinBank', 'logo' => 'https://cdn.vietqr.io/img/ICB.png', 'transferSupported' => 1, 'lookupSupported' => 1, 'short_name' => 'VietinBank', 'support' => 3, 'isTransfer' => 1, 'swift_code' => 'ICBVVNVX'];

    protected function defineEnvironment($app): void
    {
        $app['config']->set('cache.default', 'array');
        $app['config']->set('vietqr.banks.source', 'api');
    }

    /**
     * @param  list<mixed>  $data
     */
    private function fakeApi(array $data, string $code = '00'): void
    {
        Http::fake(['api.vietqr.io/*' => Http::response(['code' => $code, 'desc' => 'ok', 'data' => $data])]);
    }

    private function freshRepository(): BankRepository
    {
        $this->app->forgetScopedInstances();

        return $this->app->make(BankRepository::class);
    }

    public function test_it_serves_the_live_list_and_caches_it(): void
    {
        $this->fakeApi([self::NEW_BANK, self::ICB]);

        $banks = $this->freshRepository();

        $this->assertInstanceOf(RemoteBankRepository::class, $banks);
        $this->assertSame('999999', $banks->find('newbank')?->bin);
        $this->assertTrue($banks->find('NEW')?->transferSupported);
        $this->assertCount(2, $banks->all());
        $this->assertNull($banks->find('VCB'), 'the live list replaces the bundled one');

        // The next request reads the cache, not the API.
        $this->assertSame('999999', $this->freshRepository()->find('999999')?->bin);
        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request) => $request->url() === 'https://api.vietqr.io/v2/banks' && $request->method() === 'GET');

        // Only plain data is cached.
        $cached = Cache::get('vietqr:banks');
        $this->assertIsArray($cached);
        $this->assertSame('999999', $cached[0]['bin']);
        $this->assertFalse(Cache::has('vietqr:banks:fetching'));
    }

    public function test_transfers_resolve_banks_from_the_live_list(): void
    {
        $this->fakeApi([self::NEW_BANK]);

        $this->assertStringContainsString('0006999999', VietQr::make('NewBank', '123456')->payload());
    }

    public function test_it_falls_back_to_the_bundled_list_and_waits_before_retrying(): void
    {
        Log::spy();
        Http::fake(['*' => Http::response('Service Unavailable', 503)]);

        $this->assertSame('970436', $this->freshRepository()->find('VCB')?->bin);
        $this->assertSame([], Cache::get('vietqr:banks'));
        $this->assertFalse(Cache::has('vietqr:banks:fetching'));

        // Within the retry window nothing is fetched again.
        $this->assertSame('970415', $this->freshRepository()->find('ICB')?->bin);
        Http::assertSentCount(1);
        Log::shouldHaveReceived('warning')->once();
    }

    public function test_a_connection_failure_is_not_fatal(): void
    {
        Http::fake(fn () => throw new ConnectionException('cURL error 28: Operation timed out'));

        $this->assertSame('970436', $this->freshRepository()->find('VCB')?->bin);
        $this->assertGreaterThan(50, count($this->freshRepository()->all()));
    }

    public function test_an_unexpected_body_is_not_trusted(): void
    {
        foreach ([
            Http::response('<html>login</html>'),
            Http::response(['code' => '99', 'desc' => 'error', 'data' => [self::ICB]]),
            Http::response(['code' => '00', 'data' => 'banks']),
            Http::response(['code' => '00', 'data' => []]),
            Http::response(['code' => '00', 'data' => [['bin' => 'abc'], 'junk', null]]),
            Http::response(['code' => '00', 'data' => array_fill(0, 1001, self::ICB)]),
        ] as $response) {
            Cache::flush();
            Http::swap(new \Illuminate\Http\Client\Factory);
            Http::fake(['*' => $response]);

            $banks = $this->freshRepository();

            $this->assertSame('970436', $banks->find('VCB')?->bin);
            $this->assertNull($banks->find('NEW'));
        }
    }

    public function test_unusable_entries_are_dropped_from_the_live_list(): void
    {
        $this->fakeApi([
            self::NEW_BANK,
            ['code' => 'BAD', 'bin' => '12345'],
            'junk',
            array_merge(self::ICB, ['logo' => 'javascript:alert(1)', 'name' => ['x']]),
        ]);

        $banks = $this->freshRepository()->all();

        $this->assertCount(2, $banks);
        $this->assertNull($banks[1]->logo);
        $this->assertSame('ICB', $banks[1]->name, 'a missing name falls back to the code');
    }

    public function test_the_url_must_be_https(): void
    {
        Http::fake();
        config()->set('vietqr.banks.url', 'http://api.vietqr.io/v2/banks');

        $this->assertSame('970436', $this->freshRepository()->find('VCB')?->bin);
        Http::assertNothingSent();
    }

    public function test_only_one_process_fetches_at_a_time(): void
    {
        $this->fakeApi([self::NEW_BANK]);
        Cache::put('vietqr:banks:fetching', true, 30);

        $banks = $this->freshRepository();

        $this->assertSame('970436', $banks->find('VCB')?->bin);
        $this->assertNull($banks->find('NEW'));
        Http::assertNothingSent();
        $this->assertFalse(Cache::has('vietqr:banks'));
    }

    public function test_cached_entries_are_checked_again(): void
    {
        Http::fake();
        Cache::put('vietqr:banks', [self::NEW_BANK, ['bin' => "970436\n", 'code' => 'VCB'], 'junk', ['code' => 'X', 'bin' => '111111', 'logo' => 'http://insecure.test/x.png']], 60);

        $banks = $this->freshRepository()->all();

        $this->assertSame(['999999', '111111'], array_map(fn ($bank) => $bank->bin, $banks));
        $this->assertNull($banks[1]->logo);
        Http::assertNothingSent();
    }

    public function test_refresh_fetches_now_and_reports_failures(): void
    {
        $this->fakeApi([self::NEW_BANK, self::ICB]);

        $banks = new RemoteBankRepository(Http::getFacadeRoot(), Cache::store(), new SnapshotBankRepository, ttl: 60);

        $this->assertCount(2, $banks->refresh());
        $this->assertCount(2, $banks->all());

        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake(['*' => Http::response(null, 500)]);

        $this->expectException(BankListException::class);
        (new RemoteBankRepository(Http::getFacadeRoot(), Cache::store(), new SnapshotBankRepository))->refresh();
    }

    public function test_the_request_is_bounded(): void
    {
        $options = [];
        Http::fake(function (Request $request, array $requestOptions) use (&$options) {
            $options = $requestOptions;

            return Http::response(['code' => '00', 'data' => [self::NEW_BANK]]);
        });
        config()->set('vietqr.banks.timeout', 3);
        config()->set('vietqr.banks.connect_timeout', 1.5);

        $this->assertCount(1, $this->freshRepository()->all());

        $this->assertEquals(3, $options['timeout']);
        $this->assertEquals(1.5, $options['connect_timeout']);
        $this->assertSame(3, $options['allow_redirects']['max']);
        $this->assertSame(['https'], $options['allow_redirects']['protocols']);
        Http::assertSent(fn (Request $request) => $request->hasHeader('Accept', 'application/json'));
    }
}
