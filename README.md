# E-Library

Aplikasi perpustakaan sekolah berbasis Laravel + Livewire (Flux UI). Mendukung buku fisik
(eksemplar, serah terima, denda, stock opname) dan buku digital (baca online PDF dan ePub
selama masa pinjam).

## Kebutuhan

- PHP 8.3 atau lebih baru
- Composer dan Node.js 22
- SQLite (lokal) atau PostgreSQL (production)

## Menjalankan secara lokal

```bash
composer setup          # install, salin .env, key:generate, migrate, npm build
php artisan db:seed     # akun demo + data contoh (hanya di lingkungan non-production)
composer dev            # server, queue, dan Vite sekaligus
```

Akun demo (hanya untuk lokal, jangan dipakai di server sungguhan):
`admin@example.com`, `petugas@example.com`, `user@example.com`, semuanya berpassword `12345678`.

Pemeriksaan kode dan tes:

```bash
composer lint:check     # Pint
composer types:check    # PHPStan
php artisan test        # Pest
```

## Pasang di server (production)

Salin `.env.production.example` menjadi `.env`, isi semua nilai bertanda `GANTI`, lalu ikuti
langkah di bagian atas berkas itu. Buat admin pertama dengan
`php artisan user:buat-admin email@sekolah.sch.id`.

### Cron dan queue worker wajib berjalan

Dua pekerjaan otomatis bergantung pada scheduler dan antrean. Tanpa keduanya, fitur ini diam-diam
tidak bekerja:

| Perintah terjadwal | Jadwal | Fungsi |
| --- | --- | --- |
| `loans:expire-overdue` | tiap menit | Menandai pengajuan aktif yang lewat batas dan belum diserahkan sebagai `kadaluarsa`, sehingga eksemplarnya bebas lagi. |
| `loans:send-reminders` | tiap hari 08:00 | Mengirim pengingat jatuh tempo dan keterlambatan buku fisik. |

Yang perlu aktif di server:

1. **Cron** tiap menit untuk scheduler:
   ```cron
   * * * * * cd /path/ke/e-library && php artisan schedule:run >> /dev/null 2>&1
   ```
2. **Queue worker** (jalankan lewat Supervisor atau systemd supaya hidup kembali kalau mati):
   ```bash
   php artisan queue:work --tries=3
   ```

Pengingat dikirim lewat antrean (`QUEUE_CONNECTION=database`), jadi perlu worker, bukan hanya cron.

### Email

Di `.env.example` (lokal) `MAIL_MAILER=log`: email **tidak benar-benar terkirim**, hanya ditulis ke
`storage/logs`. Itu wajar untuk pengembangan, tetapi di server isi `MAIL_MAILER=smtp` beserta
host, port, username, dan password SMTP (lihat `.env.production.example`). Notifikasi di dalam
aplikasi tetap muncul walau email belum diatur.

Perintah `loans:expire-overdue` dan `loans:send-reminders --dry-run` bisa dijalankan manual untuk
mengecek hasilnya.

## Keterbatasan yang diketahui

Hal-hal berikut disengaja atau diterima untuk cakupan e-library sekolah ini. Dicatat di sini supaya
jelas kalau ditanyakan.

1. **Registrasi tanpa verifikasi email.** Fitur `Features::emailVerification()` milik Fortify tidak
   diaktifkan, jadi siapa pun bisa mendaftar dengan email yang tidak dimiliki. Kolom dan fitur
   autentikasi dua faktor (2FA) ada di model `User`, tetapi tidak diaktifkan untuk pendaftaran.
   Dampak praktisnya kecil untuk lingkungan sekolah (akun baru berperan `user` dan tetap harus
   disetujui petugas untuk meminjam), tetapi verifikasi email sebaiknya diaktifkan kalau aplikasi
   dibuka untuk umum. Untuk mengaktifkannya, tambahkan `Features::emailVerification()` di
   `config/fortify.php`, implementasikan `MustVerifyEmail` di `User`, dan pasang middleware `verified`
   pada rute; pastikan email sungguhan sudah dikonfigurasi lebih dulu.
2. **Pembatasan unduhan buku digital hanya penghalang ringan, bukan DRM.** Endpoint
   `read/{loan}/stream` menolak permintaan dengan `Sec-Fetch-Dest` bertipe `document`, `iframe`,
   `embed`, atau `object`, dan pembaca menambahkan watermark serta menonaktifkan klik kanan, cetak,
   dan salin. Klien non-browser seperti `curl` tetap bisa mengambil file asalkan punya sesi login
   dan pinjaman aktif. Tujuannya mencegah unduhan iseng lewat browser, bukan menghentikan orang
   yang sengaja. Buku tetap hanya bisa diakses oleh peminjam dengan pinjaman yang masih berlaku.
3. **Pembaca ePub dan PDF memuat pustaka dari CDN** (`pdfjs-dist`, `epubjs`, `jszip` lewat
   jsDelivr dengan versi dikunci), jadi halaman baca butuh internet. Kalau perlu offline, pustaka
   itu bisa dipindah ke `npm` dan dibundel lewat Vite.
4. **Status `kadaluarsa` diperbarui paling lambat satu menit.** Halaman daftar, dashboard, dan laporan
   tidak lagi menjalankan query UPDATE di setiap request; pekerjaan itu dilakukan scheduler tiap menit.
   Jalur yang mengubah stok (mengajukan pinjaman, peminjaman langsung, klaim eksemplar) tetap
   merapikan sendiri sebelum bertindak, jadi stok tidak pernah salah hitung. Konsekuensinya, kalau cron
   mati, label status di tabel bisa tertinggal walau hak baca dan stok tetap dihitung dari waktu
   kedaluwarsa.

## Sebelum push ke GitHub

Berkas di bawah ini sudah ada di `.gitignore`, tetapi berkas yang **sudah pernah di-commit** tetap
ada di riwayat sampai dikeluarkan dari indeks Git:

```bash
git rm --cached hasil-test*.txt test-hasil*.txt phpstan-hasil.txt
git rm --cached -r --ignore-unmatch .claude .mcp.json boost.json AGENTS.md
git rm --cached --ignore-unmatch -- '*Zone.Identifier'
git commit -m "Hapus berkas hasil test dan sisa tooling dari repo"
```

Catatan:

- `.env` sudah diabaikan. Kredensial seperti `LARAGON_DB_PASSWORD` hanya boleh ada di `.env`,
  tidak pernah di `.env.example` atau `.env.production.example`. Ada tes
  (`tests/Feature/Support/EnvExampleTest.php`) yang gagal kalau itu terjadi.
- Kalau ada rahasia yang pernah ter-commit, mengeluarkannya dari indeks saja tidak cukup: ganti
  kredensialnya, dan bersihkan riwayat (misalnya dengan `git filter-repo`) sebelum repo dibuat publik.
- Berkas `*.Zone.Identifier` adalah sisa unduhan Windows (WSL); aman dihapus kapan saja:
  `find . -name '*Zone.Identifier' -not -path './vendor/*' -not -path './node_modules/*' -delete`
