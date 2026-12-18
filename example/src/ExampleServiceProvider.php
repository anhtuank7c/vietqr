<?php

declare(strict_types=1);

namespace anhtuank7c\VietQR\Example;

use Illuminate\Support\ServiceProvider;

/**
 * Registers the demo page. It is loaded by testbench.yaml ("composer serve") and by the
 * tests, never by applications that install the package.
 */
final class ExampleServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadRoutesFrom(__DIR__.'/../routes/web.php');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'vietqr-example');
    }
}
