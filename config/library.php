<?php

return [
    /*
    | Batas hari kerja (Senin-Jumat) untuk mengambil buku fisik yang sudah disetujui.
    | Lewat dari itu pengajuan hangus dan eksemplarnya bebas lagi.
    */
    'pickup_days' => 2,

    // Berapa kali satu pinjaman boleh diperpanjang
    'max_renewals' => 1,

    // Batas pinjaman aktif/pending menurut jenis anggota
    'max_loans' => ['siswa' => 3, 'guru' => 5],

    // Tanggal libur (Y-m-d): dilewati saat menghitung batas ambil dan denda keterlambatan
    'holidays' => [],
    'open_saturday' => false,

    /*
    | Denda peminjaman buku fisik (rupiah).
    | late_per_day  : denda per hari keterlambatan (dibulatkan ke atas).
    | lost          : denda buku hilang kalau eksemplar tidak punya harga beli (batch). Kalau batch
    |                 punya harga per eksemplar, harga itulah dendanya (biaya penggantian).
    | damage        : denda menurut kondisi eksemplar saat dikembalikan. Yang dikenakan hanya
    |                 selisih dari kondisi sebelum dipinjam, jadi kerusakan lama tidak didendakan.
    */
    'fine' => [
        'late_per_day' => 1000,
        'lost' => 100000,
        'damage' => [
            'baru' => 0,
            'baik' => 0,
            'rusak_ringan' => 5000,
            'rusak_berat' => 25000,
        ],
    ],
];
