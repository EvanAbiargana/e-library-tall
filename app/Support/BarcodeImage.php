<?php

namespace App\Support;

use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Picqer\Barcode\BarcodeGeneratorSVG;

final class BarcodeImage
{
    /**
     * Gambar barcode Code 128 untuk satu kode, siap dipakai di <img src="...">.
     */
    public static function dataUri(string $code): string
    {
        $svg = (new BarcodeGeneratorSVG)->getBarcode($code, BarcodeGeneratorSVG::TYPE_CODE_128, 2, 60);

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }

    /**
     * QR code (barcode 2D) untuk satu kode, dengan tepi kosong 4 modul agar mudah dipindai.
     */
    public static function qrDataUri(string $code): string
    {
        $svg = (new Writer(new ImageRenderer(new RendererStyle(200, 4), new SvgImageBackEnd)))->writeString($code);

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }
}
