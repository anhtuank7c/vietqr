<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Default receiving account
    |--------------------------------------------------------------------------
    |
    | Used when a transfer does not name a bank or account, so the account your
    | application collects money on is configured in one place. "bank" is a
    | 6-digit BIN, a bank code or a short name: 970436, VCB, Vietcombank.
    |
    */

    'account' => [
        'bank' => env('VIETQR_BANK'),
        'number' => env('VIETQR_ACCOUNT_NUMBER'),
        'name' => env('VIETQR_ACCOUNT_NAME'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Transfer description length
    |--------------------------------------------------------------------------
    |
    | Longest description accepted, counted after accents and unsupported
    | characters are removed. A longer one is rejected, never cut short, so an
    | order code cannot silently go missing. The format allows up to 95, but
    | many banking apps show or keep less.
    |
    */

    'memo_max_length' => 50,

    /*
    |--------------------------------------------------------------------------
    | QR image defaults
    |--------------------------------------------------------------------------
    |
    | format:           svg, png or jpg (jpg needs the GD extension).
    | size:             pixels, 64 to 2048.
    | margin:           quiet zone in modules, 0 to 16. Scanners expect 4.
    | error_correction: L, M, Q or H. It is raised by itself when the symbol
    |                   has room to spare.
    |
    */

    'qr' => [
        'format' => 'svg',
        'size' => 480,
        'margin' => 4,
        'error_correction' => 'M',
        'jpeg_quality' => 90,
    ],

    /*
    |--------------------------------------------------------------------------
    | Bank list
    |--------------------------------------------------------------------------
    |
    | Bank codes and short names are resolved to a BIN with a bank list.
    |
    | source "snapshot": the list shipped with this package. No network.
    | source "api":      the live list from "url", cached for "ttl" seconds.
    |                    When it cannot be fetched the snapshot is used and
    |                    the fetch is retried after "retry_after" seconds.
    |                    Schedule `php artisan vietqr:banks-sync` more often
    |                    than "ttl" to keep web requests off the network.
    |
    | A 6-digit BIN never needs the list.
    |
    */

    'banks' => [
        'source' => env('VIETQR_BANKS_SOURCE', 'snapshot'),
        'url' => 'https://api.vietqr.io/v2/banks',
        'timeout' => 2,
        'connect_timeout' => 1,
        'cache' => [
            'store' => env('VIETQR_CACHE_STORE'),
            'key' => 'vietqr:banks',
            'ttl' => 86400,
            'retry_after' => 300,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Quick Link
    |--------------------------------------------------------------------------
    |
    | Quick Links are URLs of template images drawn by img.vietqr.io. Whoever
    | loads such an image sends the account, amount and description to that
    | service. template: compact2, compact, qr_only, print, or a custom id.
    |
    */

    'quick_link' => [
        'url' => 'https://img.vietqr.io/image',
        'template' => 'compact2',
        'format' => 'png',
    ],

];
