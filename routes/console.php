<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Pengingat jatuh tempo dan keterlambatan buku fisik. Butuh cron `schedule:run` dan worker `queue:work`.
Schedule::command('loans:send-reminders')->dailyAt('08:00')->withoutOverlapping();

// Rapikan peminjaman yang kadaluarsa tiap menit. Halaman hanya membaca hasilnya; hanya jalur yang
// mengubah stok (ajukan pinjam, peminjaman langsung, klaim eksemplar) tetap merapikan sendiri.
// Butuh cron `schedule:run`.
Schedule::command('loans:expire-overdue')->everyMinute()->withoutOverlapping();
