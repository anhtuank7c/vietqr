<?php

declare(strict_types=1);

use anhtuank7c\VietQR\Example\DemoController;
use Illuminate\Support\Facades\Route;

// The demo keeps no state, so it needs neither sessions nor cookies: both routes are plain GETs.
Route::get('/', [DemoController::class, 'show'])->name('vietqr.example');

Route::get('/qr.{format}', [DemoController::class, 'image'])
    ->whereIn('format', ['svg', 'png', 'jpg'])
    ->name('vietqr.example.image');
