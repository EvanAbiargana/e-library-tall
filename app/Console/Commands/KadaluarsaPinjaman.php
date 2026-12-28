<?php

namespace App\Console\Commands;

use App\Models\Loan;
use App\Models\Reservation;
use Illuminate\Console\Command;

/**
 * Tandai pengajuan aktif yang lewat batas waktu dan belum diserahkan sebagai kadaluarsa.
 * Dijadwalkan tiap menit di routes/console.php, jadi halaman daftar, dashboard, dan laporan
 * tidak perlu menjalankan query UPDATE di setiap request.
 */
class KadaluarsaPinjaman extends Command
{
    protected $signature = 'loans:expire-overdue';

    protected $description = 'Tandai peminjaman aktif yang lewat batas waktu dan belum diserahkan sebagai kadaluarsa';

    public function handle(): int
    {
        $count = Loan::expireOverdue();
        Reservation::sync();

        $this->info("{$count} peminjaman ditandai kadaluarsa.");

        return self::SUCCESS;
    }
}
