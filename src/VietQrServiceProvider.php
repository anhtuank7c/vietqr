<?php

declare(strict_types=1);

namespace anhtuank7c\VietQR;

use anhtuank7c\VietQR\Banks\RemoteBankRepository;
use anhtuank7c\VietQR\Banks\SnapshotBankRepository;
use anhtuank7c\VietQR\Console\SyncBanksCommand;
use anhtuank7c\VietQR\Contracts\BankRepository;
use anhtuank7c\VietQR\View\Components\QrImage;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Client\Factory as Http;
use Illuminate\Support\ServiceProvider;
use Illuminate\View\Compilers\BladeCompiler;
use Psr\Log\LoggerInterface;

class VietQrServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/vietqr.php', 'vietqr');

        // Scoped, not singleton: under Octane and in queue workers each request or job gets a fresh
        // instance, so a refreshed bank list or changed configuration is picked up.
        $this->app->scoped(BankRepository::class, static function (Application $app): BankRepository {
            $config = (array) $app->make('config')->get('vietqr.banks', []);
            $snapshot = new SnapshotBankRepository;

            if (($config['source'] ?? 'snapshot') !== 'api') {
                return $snapshot;
            }

            $cache = (array) ($config['cache'] ?? []);

            return new RemoteBankRepository(
                http: $app->make(Http::class),
                cache: $app->make('cache')->store($cache['store'] ?? null),
                fallback: $snapshot,
                url: (string) ($config['url'] ?? 'https://api.vietqr.io/v2/banks'),
                cacheKey: (string) ($cache['key'] ?? 'vietqr:banks'),
                ttl: (int) ($cache['ttl'] ?? 86400),
                retryAfter: (int) ($cache['retry_after'] ?? 300),
                timeout: (float) ($config['timeout'] ?? 2),
                connectTimeout: (float) ($config['connect_timeout'] ?? 1),
                logger: $app->bound(LoggerInterface::class) ? $app->make(LoggerInterface::class) : null,
            );
        });

        $this->app->scoped(VietQr::class, static fn (Application $app): VietQr => new VietQr(
            $app->make(BankRepository::class),
            (array) $app->make('config')->get('vietqr', []),
        ));

        $this->app->alias(VietQr::class, 'vietqr');
    }

    public function boot(): void
    {
        // <x-vietqr />, registered only once Blade is actually used.
        $this->callAfterResolving(BladeCompiler::class, static function (BladeCompiler $blade): void {
            $blade->component('vietqr', QrImage::class);
        });

        if ($this->app->runningInConsole()) {
            $this->publishes([__DIR__.'/../config/vietqr.php' => $this->app->configPath('vietqr.php')], 'vietqr-config');

            $this->commands([SyncBanksCommand::class]);
        }
    }
}
