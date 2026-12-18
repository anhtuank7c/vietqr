<?php

declare(strict_types=1);

namespace anhtuank7c\VietQR\Rendering;

use anhtuank7c\VietQR\Qr\Matrix;

/**
 * Draws a QR symbol as a standalone SVG: a white square and one black path.
 * Nothing but integers computed here ends up in the markup.
 */
final class SvgRenderer
{
    /**
     * @param  int  $size  Width and height in pixels.
     * @param  int  $margin  Quiet zone in modules.
     */
    public static function render(Matrix $matrix, int $size, int $margin): string
    {
        $modules = $matrix->size + 2 * $margin;

        $path = '';
        foreach ($matrix->rows as $y => $row) {
            // One closed rectangle per horizontal run of dark modules.
            preg_match_all('/1+/', $row, $runs, PREG_OFFSET_CAPTURE);
            $top = $y + $margin;
            foreach ($runs[0] as [$run, $x]) {
                $width = strlen($run);
                $path .= 'M'.($x + $margin).' '.$top.'h'.$width.'v1h-'.$width.'z';
            }
        }

        return '<svg xmlns="http://www.w3.org/2000/svg" width="'.$size.'" height="'.$size.'" viewBox="0 0 '.$modules.' '.$modules.'" shape-rendering="crispEdges">'
            .'<rect width="'.$modules.'" height="'.$modules.'" fill="#ffffff"/><path fill="#000000" d="'.$path.'"/></svg>';
    }
}
