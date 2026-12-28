@php
    $type = $member->member_type ?? 'siswa';
    $code = $member->cardCode();
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('Kartu Anggota') }} - {{ $member->name }}</title>
    <style>
        :root { --ink: #16262e; --accent: #0f5e63; --page: #e9eef0; }
        .guru { --accent: #7a2e3a; }
        * { box-sizing: border-box; margin: 0; padding: 0; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        body { font-family: "Segoe UI", system-ui, Arial, sans-serif; color: var(--ink); background: var(--page); padding: 24px 12px; }
        .sheet { display: flex; flex-wrap: wrap; justify-content: center; gap: 6mm; zoom: 1.35; }
        .card { position: relative; width: 85.6mm; height: 54mm; overflow: hidden; background: #fff; border: 0.3mm solid #c5d0d4; border-radius: 3.2mm; }
        .head { height: 13mm; padding: 2.6mm 5mm; background: var(--accent); color: #fff; }
        .head strong { display: block; font: 700 10.5pt Georgia, "Times New Roman", serif; }
        .head span { font-size: 7pt; }
        .info { position: absolute; left: 5mm; top: 17mm; width: 47mm; }
        .name { font: 700 12pt/1.15 Georgia, "Times New Roman", serif; max-height: 10mm; overflow: hidden; overflow-wrap: anywhere; }
        .info p { margin-top: 1.2mm; font-size: 8pt; }
        .qr { position: absolute; right: 4mm; top: 16mm; width: 26mm; text-align: center; }
        .qr img { display: block; width: 26mm; height: 26mm; }
        .qr b { display: block; font-size: 8pt; letter-spacing: 0.3mm; overflow-wrap: anywhere; }
        /* Deretan punggung buku di atas rak */
        .spines { position: absolute; left: 5mm; bottom: 3mm; width: 47mm; height: 8mm; border-bottom: 0.7mm solid var(--ink); }
        .spines i { position: absolute; bottom: 0; width: 2.6mm; border-radius: 0.5mm 0.5mm 0 0; background: var(--accent); }
        .back { padding: 6mm; font-size: 8pt; line-height: 1.45; }
        .back h2 { font: 700 10pt Georgia, "Times New Roman", serif; color: var(--accent); margin-bottom: 2mm; }
        .back ul { padding-left: 4mm; }
        .actions { margin-top: 24px; display: flex; justify-content: center; gap: 8px; }
        .actions a, .actions button { font: 600 14px system-ui, sans-serif; padding: 10px 18px; border-radius: 8px; border: 1px solid var(--accent); cursor: pointer; text-decoration: none; }
        .actions button { background: var(--accent); color: #fff; }
        .actions a { color: var(--accent); background: #fff; }
        @media (max-width: 480px) { .sheet { zoom: 1; } }
        @page { margin: 10mm; }
        @media print { body { background: #fff; padding: 0; } .sheet { zoom: 1; justify-content: flex-start; } .card { break-inside: avoid; } .actions { display: none; } }
    </style>
</head>
<body class="{{ $type }}">
    <main class="sheet">
        <section class="card">
            <header class="head">
                <strong>{{ __('Kartu Anggota Perpustakaan') }}</strong>
                <span>{{ config('app.name') }}</span>
            </header>
            <div class="info">
                <div class="name">{{ $member->name }}</div>
                <p>{{ $type === 'guru' ? __('Guru') : __('Siswa') }}{{ $member->class_name ? ', '.__('Kelas').' '.$member->class_name : '' }}</p>
            </div>
            <div class="qr">
                <img src="{{ \App\Support\BarcodeImage::qrDataUri($code) }}" alt="QR {{ $code }}">
                <b>{{ $code }}</b>
            </div>
            <div class="spines" aria-hidden="true">
                @foreach ([6, 7.2, 5, 6.6, 4.4, 7, 5.6, 6.2] as $i => $height)
                    <i style="left: {{ $i * 3.1 }}mm; height: {{ $height }}mm; opacity: {{ [1, 0.55, 0.8, 0.35][$i % 4] }}"></i>
                @endforeach
            </div>
        </section>
        <section class="card back">
            <h2>{{ __('Ketentuan') }}</h2>
            <ul>
                <li>{{ __('Tunjukkan kartu ini saat meminjam dan mengembalikan buku.') }}</li>
                <li>{{ __('Maksimal :max pinjaman sekaligus.', ['max' => $member->maxLoans()]) }}</li>
                <li>{{ __('Kartu tidak boleh dipinjamkan kepada orang lain.') }}</li>
                <li>{{ __('Jika kartu hilang, segera lapor ke petugas.') }}</li>
            </ul>
        </section>
    </main>
    <div class="actions">
        <a href="{{ url()->previous() }}">{{ __('Kembali') }}</a>
        <button type="button" onclick="window.print()">{{ __('Cetak kartu') }}</button>
    </div>
</body>
</html>
