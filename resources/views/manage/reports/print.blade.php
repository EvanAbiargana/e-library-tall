<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('Laporan Peminjaman') }}</title>
    <style>
        * { box-sizing: border-box; }
        body { font-family: Arial, Helvetica, sans-serif; font-size: 12px; color: #000; margin: 0; padding: 24px; }
        h1 { font-size: 18px; margin: 0 0 4px; text-align: center; text-transform: uppercase; }
        .sub { text-align: center; margin: 0 0 16px; }
        .meta { display: flex; justify-content: space-between; gap: 24px; margin-bottom: 12px; }
        .meta table { width: auto; margin: 0; }
        .meta td { border: 0; padding: 1px 8px 1px 0; }
        table { width: 100%; border-collapse: collapse; margin-top: 8px; }
        th, td { border: 1px solid #444; padding: 4px 6px; text-align: left; vertical-align: top; }
        th { background: #e5e5e5; }
        thead { display: table-header-group; }
        tr { page-break-inside: avoid; }
        .summary th, .summary td { text-align: center; }
        .sign { margin-top: 32px; width: 240px; margin-left: auto; text-align: center; page-break-inside: avoid; }
        .sign .space { height: 70px; }
        .toolbar { margin-bottom: 16px; display: flex; gap: 8px; }
        .toolbar button, .toolbar a { padding: 6px 14px; border: 1px solid #444; background: #fff; border-radius: 4px; cursor: pointer; text-decoration: none; color: #000; font-size: 13px; }
        @page { size: A4 landscape; margin: 14mm; }
        @media print { .toolbar { display: none; } body { padding: 0; } }
    </style>
</head>
<body>
    <div class="toolbar">
        <button type="button" onclick="window.print()">{{ __('Cetak') }}</button>
        <a href="{{ route('manage.reports.index') }}">{{ __('Kembali') }}</a>
    </div>

    <h1>{{ __('Laporan Peminjaman Buku') }}</h1>
    <p class="sub">{{ config('app.name') }}</p>

    <div class="meta">
        <table>
            <tr><td>{{ __('Periode') }}</td><td>: {{ $periode }}</td></tr>
            <tr><td>{{ __('Status') }}</td><td>: {{ $statusLabel }}</td></tr>
            <tr><td>{{ __('Jumlah data') }}</td><td>: {{ $loans->count() }}</td></tr>
        </table>
        <table>
            <tr><td>{{ __('Dicetak oleh') }}</td><td>: {{ $printedBy }}</td></tr>
            <tr><td>{{ __('Waktu cetak') }}</td><td>: {{ $printedAt->translatedFormat('d/m/Y H:i') }}</td></tr>
        </table>
    </div>

    <table class="summary">
        <thead>
            <tr>
                @foreach (\App\Models\Loan::STATUSES as $s)
                    <th>{{ ucfirst($s) }}</th>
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

    <table>
        <thead>
            <tr>
                <th style="width:30px">{{ __('No') }}</th>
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
                    <td>{{ $loan->bookItem?->code ?? '-' }}</td>
                    <td>{{ ucfirst($loan->status) }}</td>
                    <td>{{ $loan->requested_at?->translatedFormat('d/m/Y H:i') ?? '-' }}</td>
                    <td>{{ $loan->approver?->name ?? '-' }}</td>
                    <td>{{ $loan->duration_days ? $loan->duration_days.' hari' : '-' }}</td>
                    <td>{{ $loan->expires_at?->translatedFormat('d/m/Y H:i') ?? '-' }}</td>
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