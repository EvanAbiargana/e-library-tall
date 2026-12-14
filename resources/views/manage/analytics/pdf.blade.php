<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8">
    <title>{{ __('Analitik Peminjaman') }}</title>
    <style>
        @page { margin: 14mm 12mm 16mm 12mm; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 9px; color: #000; }
        h1 { font-size: 15px; text-align: center; margin: 0 0 2px; text-transform: uppercase; }
        h2 { font-size: 11px; margin: 14px 0 4px; page-break-after: avoid; }
        .sub { text-align: center; margin: 0 0 10px; }
        table { width: 100%; border-collapse: collapse; }
        .meta td { padding: 1px 6px 1px 0; vertical-align: top; }
        .data th, .data td { border: 1px solid #444; padding: 3px 4px; text-align: left; vertical-align: top; }
        .data th { background: #e5e5e5; }
        .data thead { display: table-header-group; }
        .data tr { page-break-inside: avoid; }
        .footer { position: fixed; bottom: -10mm; left: 0; right: 0; text-align: center; font-size: 8px; color: #555; }
        .pagenum:before { content: counter(page); }
    </style>
</head>
<body>
    <div class="footer">{{ config('app.name') }} · {{ __('Halaman') }} <span class="pagenum"></span></div>

    <h1>{{ __('Analitik Peminjaman') }}</h1>
    <p class="sub">{{ config('app.name') }}</p>

    <table class="meta">
        <tr>
            <td>{{ __('Periode') }}</td>
            <td>: {{ $analytics->from->format('d/m/Y') }} – {{ $analytics->to->format('d/m/Y') }} ({{ $analytics->days() }} {{ __('hari') }})</td>
            <td>{{ __('Dicetak oleh') }}</td><td>: {{ $printedBy }}</td>
        </tr>
        <tr>
            <td></td><td></td>
            <td>{{ __('Waktu cetak') }}</td><td>: {{ $printedAt->format('d/m/Y H:i') }}</td>
        </tr>
    </table>

    @foreach ($sections as $section)
        <h2>{{ $section['title'] }}</h2>
        <table class="data">
            <thead>
                <tr>
                    @foreach ($section['headings'] as $heading)
                        <th>{{ $heading }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @forelse ($section['rows'] as $row)
                    <tr>
                        @foreach ($row as $cell)
                            <td>{{ $cell ?? '-' }}</td>
                        @endforeach
                    </tr>
                @empty
                    <tr><td colspan="{{ count($section['headings']) }}" style="text-align:center">{{ __('Tidak ada data pada periode ini.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    @endforeach
</body>
</html>