<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('Label Eksemplar') }}</title>
    <style>
        * { box-sizing: border-box; }
        body { font-family: Arial, Helvetica, sans-serif; color: #000; margin: 0; padding: 16px; }
        .toolbar { margin-bottom: 16px; display: flex; gap: 8px; align-items: center; }
        .toolbar button, .toolbar a { padding: 6px 14px; border: 1px solid #444; background: #fff; border-radius: 4px; cursor: pointer; text-decoration: none; color: #000; font-size: 13px; }
        .sheet { display: grid; grid-template-columns: repeat(3, 60mm); gap: 3mm; }
        .label { width: 60mm; height: 30mm; border: 1px dashed #999; padding: 2mm; overflow: hidden;
                 display: flex; flex-direction: column; justify-content: space-between; break-inside: avoid; page-break-inside: avoid; }
        .lib { display: flex; justify-content: space-between; gap: 2mm; font-size: 6pt; text-transform: uppercase; letter-spacing: .5px; color: #444; }
        .title { font-size: 8pt; font-weight: bold; line-height: 1.15; overflow: hidden;
                 display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; }
        .barcode { display: block; width: 100%; height: 10mm; }
        .scan { display: flex; align-items: center; gap: 2mm; min-height: 0; }
        .scan .info { min-width: 0; flex: 1; }
        .qr { display: block; width: 19mm; height: 19mm; flex: none; }
        .code { font-family: "Courier New", monospace; font-size: 8pt; text-align: center; }
        .loc { max-width: 60%; overflow: hidden; white-space: nowrap; text-overflow: ellipsis; font-weight: bold; color: #000; }
        @page { size: A4; margin: 10mm; }
        @media print { body { padding: 0; } .toolbar { display: none; } .label { border-color: #bbb; } }
    </style>
</head>
<body>
    <div class="toolbar">
        <button type="button" onclick="window.print()">{{ __('Cetak') }}</button>
        <a href="{{ $backUrl }}">{{ __('Kembali') }}</a>
        <a href="{{ request()->fullUrlWithQuery(['type' => $qr ? '1d' : 'qr']) }}">{{ $qr ? __('Pakai barcode garis') : __('Pakai QR code') }}</a>
        <span>{{ $labels->count() }} {{ __('label') }}</span>
    </div>

    <div class="sheet">
        @foreach ($labels as $label)
            <div class="label">
                <div class="lib">
                    <span>{{ config('app.name') }}</span>
                    @if ($label['location'])
                        <span class="loc">{{ $label['location'] }}</span>
                    @endif
                </div>
                @if ($qr)
                    <div class="scan">
                        <img class="qr" src="{{ $label['barcode'] }}" alt="{{ $label['code'] }}">
                        <div class="info">
                            <div class="title">{{ $label['title'] }}</div>
                            <div class="code">{{ $label['code'] }}</div>
                        </div>
                    </div>
                @else
                    <div class="title">{{ $label['title'] }}</div>
                    <img class="barcode" src="{{ $label['barcode'] }}" alt="{{ $label['code'] }}">
                    <div class="code">{{ $label['code'] }}</div>
                @endif
            </div>
        @endforeach
    </div>
</body>
</html>