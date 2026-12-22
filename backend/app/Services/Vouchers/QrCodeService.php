<?php

declare(strict_types=1);

namespace App\Services\Vouchers;

use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Renderer\GDLibRenderer;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

final class QrCodeService
{
    public function svg(string $content, int $size = 320): string
    {
        $renderer = new ImageRenderer(new RendererStyle($size, 2), new SvgImageBackEnd);

        return (new Writer($renderer))->writeString($content, 'UTF-8', ErrorCorrectionLevel::M());
    }

    /**
     * A PNG for documents that do not draw SVG reliably (the e-mailed voucher PDF). With $margin 0 the document itself
     * must leave the quiet zone of 4 modules around the code.
     */
    public function png(string $content, int $size = 600, int $margin = 2): string
    {
        return (new Writer(new GDLibRenderer($size, $margin)))->writeString($content, 'UTF-8', ErrorCorrectionLevel::M());
    }
}
