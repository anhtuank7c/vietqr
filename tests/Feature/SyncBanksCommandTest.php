<?php

declare(strict_types=1);

namespace anhtuank7c\VietQR\Tests\Feature;

use anhtuank7c\VietQR\Tests\TestCase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class SyncBanksCommandTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        $app['config']->set('cache.default', 'array');
    }

    public function test_it_has_nothing_to_do_for_the_bundled_list(): void
    {
        Http::fake();

        $this->artisan('vietqr:banks-sync')
            ->expectsOutputToContain('Nothing to sync')
            ->assertSuccessful();

        Http::assertNothingSent();
    }

    public function test_it_caches_the_live_list(): void
    {
        config()->set('vietqr.banks.source', 'api');
        Http::fake(['api.vietqr.io/*' => Http::response(['code' => '00', 'data' => [
            ['id' => 17, 'name' => 'VietinBank', 'code' => 'ICB', 'bin' => '970415', 'shortName' => 'VietinBank'],
            ['id' => 43, 'name' => 'Vietcombank', 'code' => 'VCB', 'bin' => '970436', 'shortName' => 'Vietcombank'],
        ]])]);

        $this->artisan('vietqr:banks-sync')
            ->expectsOutputToContain('Cached 2 banks')
            ->assertSuccessful();

        $this->assertCount(2, Cache::get('vietqr:banks'));
    }

    public function test_it_fails_when_the_list_cannot_be_fetched(): void
    {
        config()->set('vietqr.banks.source', 'api');
        Cache::put('vietqr:banks', [['code' => 'OLD', 'bin' => '111111']], 60);
        Http::fake(['*' => Http::response('nope', 502)]);

        $this->artisan('vietqr:banks-sync')
            ->expectsOutputToContain('Could not fetch the bank list')
            ->assertFailed();

        // A failed sync leaves the cached list in place.
        $this->assertSame('111111', Cache::get('vietqr:banks')[0]['bin']);
    }
}
