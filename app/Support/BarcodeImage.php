<?php

namespace App\Support;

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
}
