<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('Surat Bebas Pustaka') }} - {{ $member->name }}</title>
    <style>
        body { font: 12pt/1.6 Georgia, "Times New Roman", serif; max-width: 170mm; margin: 0 auto; padding: 24px; color: #000; background: #fff; }
        h1 { font-size: 15pt; text-align: center; border-bottom: 3px double #000; padding-bottom: 8px; }
        td { padding-right: 12px; vertical-align: top; }
        .sign { margin-left: auto; margin-top: 40px; width: 65mm; }
        @media print { button { display: none; } body { padding: 0; } }
    </style>
</head>
<body>
    @if ($loans->isEmpty() && $fine === 0)
        <h1>{{ __('Surat Bebas Pustaka') }}<br>{{ config('app.name') }}</h1>
        <p>{{ __('Yang bertanda tangan di bawah ini menerangkan bahwa:') }}</p>
        <table>
            <tr><td>{{ __('Nama') }}</td><td>: {{ $member->name }}</td></tr>
            <tr><td>{{ __('NIS / NIP') }}</td><td>: {{ $member->member_no ?? $member->cardCode() }}</td></tr>
            <tr><td>{{ __('Kelas') }}</td><td>: {{ $member->class_name ?? '-' }}</td></tr>
        </table>
        <p>{{ __('tidak memiliki pinjaman buku maupun tunggakan denda di perpustakaan.') }}</p>
        <div class="sign">{{ now()->translatedFormat('d F Y') }}<br>{{ __('Petugas Perpustakaan') }}<br><br><br><br>( {{ auth()->user()->name }} )</div>
        <p><button onclick="window.print()">{{ __('Cetak') }}</button></p>
    @else
        <h1>{{ __('Belum bisa diterbitkan') }}</h1>
        <p>{{ $member->name }}</p>
        <ul>
            @foreach ($loans as $loan)
                <li>{{ $loan->book?->title }} ({{ $loan->format }}, {{ $loan->status }})</li>
            @endforeach
            @if ($fine > 0)
                <li>{{ __('Denda belum lunas: :amount', ['amount' => \App\Models\BookBatch::formatRupiah($fine)]) }}</li>
            @endif
        </ul>
    @endif
</body>
</html>
