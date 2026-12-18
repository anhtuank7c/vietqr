<?php

declare(strict_types=1);

namespace anhtuank7c\VietQR\Tests;

use anhtuank7c\VietQR\Facades\VietQr;
use anhtuank7c\VietQR\VietQrServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    protected function getPackageProviders($app): array
    {
        return [VietQrServiceProvider::class];
    }

    protected function getPackageAliases($app): array
    {
        return ['VietQr' => VietQr::class];
    }
}
