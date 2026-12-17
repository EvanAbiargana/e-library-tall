<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8">
    <title>{{ __('Laporan Peminjaman Buku') }}</title>
    <style>
        @page { margin: 14mm 12mm 16mm 12mm; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 9px; color: #000; }
        h1 { font-size: 15px; text-align: center; margin: 0 0 2px; text-transform: uppercase; }
        .sub { text-align: center; margin: 0 0 10px; }
        table { width: 100%; border-collapse: collapse; }
        .meta td { border: 0; padding: 1px 6px 1px 0; vertical-align: top; }
        .summary { margin: 8px 0; }
        .summary th, .summary td { border: 1px solid #444; padding: 3px 4px; text-align: center; }
        .summary th, .data th { background: #e5e5e5; }
        .data th, .data td { border: 1px solid #444; padding: 3px 4px; text-align: left; vertical-align: top; }
        .data thead { display: table-header-group; }
        .data tr { page-break-inside: avoid; }
        .sign { margin-top: 24px; width: 200px; margin-left: auto; text-align: center; page-break-inside: avoid; }
        .sign .space { height: 55px; }
        .footer { position: fixed; bottom: -10mm; left: 0; right: 0; text-align: center; font-size: 8px; color: #555; }
        .pagenum:before { content: counter(page); }
    </style>
</head>
<body>
    <div class="footer">{{ config('app.name') }} · {{ __('Halaman') }} <span class="pagenum"></span></div>

    <h1>{{ __('Laporan Peminjaman Buku') }}</h1>
    <p class="sub">{{ config('app.name') }}</p>

    <table class="meta">
        <tr>
            <td>{{ __('Periode') }}</td><td>: {{ $periode }}</td>
            <td>{{ __('Dicetak oleh') }}</td><td>: {{ $printedBy }}</td>
        </tr>
        <tr>
            <td>{{ __('Status') }}</td><td>: {{ $statusLabel }}</td>
            <td>{{ __('Waktu cetak') }}</td><td>: {{ $printedAt->format('d/m/Y H:i') }}</td>
        </tr>
        <tr>
            <td>{{ __('Jumlah data') }}</td><td>: {{ $loans->count() }}</td>
            <td></td><td></td>
        </tr>
    </table>

    <table class="summary">
        <thead>
            <tr>
                @foreach (\App\Models\Loan::STATUSES as $s)
                    <th>{{ __(ucfirst($s)) }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            <tr>
                @foreach (\App\Models\Loan::STATUSES as $s)
                    <td>{{ $summary[$s] ?? 0 }}</td>
                @endforeach
            </tr>
        </tbody>
    </table>

    @php
        $fineTotal = (int) $loans->sum(fn ($l) => $l->totalFine());
        $finePaid = (int) $loans->filter(fn ($l) => $l->fine_paid_at)->sum(fn ($l) => $l->totalFine());
    @endphp
    <p style="margin: 6px 0;">
        {{ __('Total denda') }}: <strong>{{ \App\Models\BookBatch::formatRupiah($fineTotal) }}</strong>
        · {{ __('Denda lunas') }}: {{ \App\Models\BookBatch::formatRupiah($finePaid) }}
        · {{ __('Denda belum lunas') }}: {{ \App\Models\BookBatch::formatRupiah($fineTotal - $finePaid) }}
    </p>

    <table class="data">
        <thead>
            <tr>
                <th style="width:24px">#</th>
                <th>{{ __('Peminjam') }}</th>
                <th>{{ __('Buku') }}</th>
                <th>{{ __('Kode item') }}</th>
                <th>{{ __('Status') }}</th>
                <th>{{ __('Diajukan') }}</th>
                <th>{{ __('Disetujui oleh') }}</th>
                <th>{{ __('Durasi') }}</th>
                <th>{{ __('Berakhir') }}</th>
                <th>{{ __('Denda') }}</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($loans as $loan)
                <tr>
                    <td>{{ $loop->iteration }}</td>
                    <td>{{ $loan->user->name }}</td>
                    <td>{{ $loan->book->title }}</td>
                    <td>{{ $loan->bookItem->code ?? '-' }}</td>
                    <td>{{ __(ucfirst($loan->status)) }}</td>
                    <td>{{ $loan->requested_at?->format('d/m/Y H:i') ?? '-' }}</td>
                    <td>{{ $loan->approver?->name ?? '-' }}</td>
                    <td>{{ $loan->duration_days ? $loan->duration_days.' '.__('hari') : '-' }}</td>
                    <td>{{ $loan->expires_at?->format('d/m/Y H:i') ?? '-' }}</td>
                    <td style="white-space:nowrap">
                        @if ($loan->totalFine() > 0)
                            {{ \App\Models\BookBatch::formatRupiah($loan->totalFine()) }}<br>{{ $loan->fine_paid_at ? __('Lunas') : __('Belum lunas') }}
                        @else
                            -
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="10" style="text-align:center">{{ __('Tidak ada data pada filter ini.') }}</td></tr>
            @endforelse
        </tbody>
    </table>

    <div class="sign">
        <div>{{ $printedAt->format('d/m/Y') }}</div>
        <div>{{ __('Petugas') }},</div>
        <div class="space"></div>
        <div><strong>{{ $printedBy }}</strong></div>
    </div>
</body>
</html>