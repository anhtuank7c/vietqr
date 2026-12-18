<?php

declare(strict_types=1);

namespace anhtuank7c\VietQR;

use anhtuank7c\VietQR\Exceptions\UnsupportedFormatException;
use anhtuank7c\VietQR\Qr\Encoder;
use anhtuank7c\VietQR\Qr\ErrorCorrection;
use anhtuank7c\VietQR\Qr\Matrix;
use anhtuank7c\VietQR\Rendering\JpegRenderer;
use anhtuank7c\VietQR\Rendering\PngRenderer;
use anhtuank7c\VietQR\Rendering\SvgRenderer;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Contracts\Support\Responsable;
use Illuminate\Http\Response;

/**
 * A VietQR code for one transfer, ready to be drawn.
 *
 * Return it from a route to send the image, echo it in Blade for inline SVG, or ask for the
 * bytes / a data URI. The symbol is encoded once, on first use, and shared by every format.
 */
final class QrCode implements Htmlable, Responsable
{
    /** Bounds for the image size in pixels; values outside are clamped. */
    public const MIN_SIZE = 64;

    public const MAX_SIZE = 2048;

    /** Largest quiet zone in modules; the QR specification asks for 4. */
    public const MAX_MARGIN = 16;

    private ?Matrix $matrix = null;

    private int $size;

    private int $margin;

    private int $jpegQuality;

    public function __construct(
        private readonly Transfer $transfer,
        private Format $format = Format::Svg,
        int $size = 480,
        int $margin = 4,
        private readonly ErrorCorrection $errorCorrection = ErrorCorrection::Medium,
        int $jpegQuality = 90,
    ) {
        $this->size = self::clamp($size, self::MIN_SIZE, self::MAX_SIZE);
        $this->margin = self::clamp($margin, 0, self::MAX_MARGIN);
        $this->jpegQuality = self::clamp($jpegQuality, 1, 100);
    }

    public function transfer(): Transfer
    {
        return $this->transfer;
    }

    /**
     * The text the QR code encodes.
     */
    public function payload(): string
    {
        return $this->transfer->payload();
    }

    /**
     * The image size asked for, in pixels.
     */
    public function pixels(): int
    {
        return $this->size;
    }

    public function matrix(): Matrix
    {
        return $this->matrix ??= Encoder::encode($this->transfer->payload(), $this->errorCorrection);
    }

    /**
     * A copy that renders in another default format.
     *
     * @throws UnsupportedFormatException
     */
    public function format(Format|string $format): static
    {
        $copy = clone $this;
        $copy->format = Format::parse($format);

        return $copy;
    }

    /**
     * A copy with another image size in pixels (64 to 2048). SVG gets exactly this size; PNG and
     * JPG use the nearest size that gives every module a whole number of pixels.
     */
    public function size(int $pixels): static
    {
        $copy = clone $this;
        $copy->size = self::clamp($pixels, self::MIN_SIZE, self::MAX_SIZE);

        return $copy;
    }

    /**
     * A copy with another quiet zone, in modules (0 to 16). Scanners expect 4.
     */
    public function margin(int $modules): static
    {
        $copy = clone $this;
        $copy->margin = self::clamp($modules, 0, self::MAX_MARGIN);

        return $copy;
    }

    public function svg(): string
    {
        return SvgRenderer::render($this->matrix(), $this->size, $this->margin);
    }

    /**
     * @return string Binary PNG.
     */
    public function png(): string
    {
        return PngRenderer::render($this->matrix(), $this->scale(), $this->margin);
    }

    /**
     * @return string Binary JPEG.
     *
     * @throws UnsupportedFormatException when the GD extension is missing.
     */
    public function jpg(): string
    {
        return JpegRenderer::render($this->matrix(), $this->scale(), $this->margin, $this->jpegQuality);
    }

    /**
     * The image in the given format, or in this code's default format.
     *
     * @throws UnsupportedFormatException
     */
    public function render(Format|string|null $format = null): string
    {
        return match ($format === null ? $this->format : Format::parse($format)) {
            Format::Svg => $this->svg(),
            Format::Png => $this->png(),
            Format::Jpg => $this->jpg(),
        };
    }

    /**
     * The image as a data: URI, for the src of an img tag or an e-mail.
     *
     * @throws UnsupportedFormatException
     */
    public function dataUri(Format|string|null $format = null): string
    {
        $format = $format === null ? $this->format : Format::parse($format);

        return 'data:'.$format->mimeType().';base64,'.base64_encode($this->render($format));
    }

    /**
     * Inline SVG markup, so that {{ $qr }} in Blade draws the code.
     */
    public function toHtml(): string
    {
        return $this->svg();
    }

    /**
     * The image as an HTTP response in the default format.
     *
     * @param  \Illuminate\Http\Request  $request
     */
    public function toResponse($request): Response
    {
        $headers = [
            'Content-Type' => $this->format->mimeType(),
            'X-Content-Type-Options' => 'nosniff',
        ];

        if ($this->format === Format::Svg) {
            // An SVG opened as a document is active content; this one needs none of it.
            $headers['Content-Security-Policy'] = "default-src 'none'; style-src 'unsafe-inline'; sandbox";
        }

        return new Response($this->render(), 200, $headers);
    }

    /** Pixels per module for raster formats. */
    private function scale(): int
    {
        return max(1, (int) round($this->size / ($this->matrix()->size + 2 * $this->margin)));
    }

    private static function clamp(int $value, int $min, int $max): int
    {
        return max($min, min($max, $value));
    }
}
