<?php

declare(strict_types=1);

namespace anhtuank7c\VietQR\View\Components;

use anhtuank7c\VietQR\VietQr;
use Illuminate\View\Component;

/**
 * <x-vietqr :amount="150000" memo="DH1024" />
 *
 * Draws the QR code as an img tag with the image embedded as a data URI. Bank and account default
 * to config vietqr.account; other attributes (class, id, ...) are passed on to the tag.
 */
class QrImage extends Component
{
    public string $src;

    public int $size;

    public string $alt;

    /**
     * @param  string|null  $bank  A 6-digit BIN, a bank code or a short name.
     * @param  int|null  $size  Width and height in pixels.
     * @param  string|null  $format  svg, png or jpg.
     *
     * @throws \anhtuank7c\VietQR\Exceptions\VietQrException
     */
    public function __construct(
        VietQr $vietQr,
        ?string $bank = null,
        ?string $account = null,
        int|string|null $amount = null,
        ?string $memo = null,
        ?int $size = null,
        ?string $format = null,
        string $alt = 'VietQR',
    ) {
        $qr = $vietQr->make($bank, $account)->amount($amount)->memo($memo)->generate();

        if ($size !== null) {
            $qr = $qr->size($size);
        }

        $this->src = $qr->dataUri($format);
        $this->size = $qr->pixels();
        $this->alt = $alt;
    }

    public function render(): string
    {
        return <<<'BLADE'
<img src="{{ $src }}" width="{{ $size }}" height="{{ $size }}" alt="{{ $alt }}" {{ $attributes }}>
BLADE;
    }
}
