<?php

namespace App\Console\Commands;

use App\Models\Loan;
use App\Notifications\LoanReminder;
use Illuminate\Console\Command;

/**
 * Kirim pengingat untuk buku fisik yang sedang dipinjam: jatuh tempo dalam 24 jam ke depan
 * atau sudah terlambat. Satu peminjaman maksimal satu pengingat per hari. Dijadwalkan harian
 * di routes/console.php.
 */
class KirimPengingatPinjaman extends Command
{
    protected $signature = 'loans:send-reminders {--dry-run : Hanya tampilkan jumlahnya, tanpa mengirim}';

    protected $description = 'Kirim pengingat jatuh tempo dan keterlambatan buku fisik (notifikasi dan email)';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $sent = ['due_soon' => 0, 'overdue' => 0];
        $skipped = 0;

        $loans = Loan::query()
            ->where('status', 'aktif')
            ->whereNotNull('handed_over_at')
            ->whereNull('returned_at')
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now()->addDay())
            ->where(fn ($q) => $q->whereNull('last_reminded_at')->orWhere('last_reminded_at', '<', now()->startOfDay()))
            ->with(['user', 'book:id,title'])
            ->orderBy('id')
            ->get();

        foreach ($loans as $loan) {
            $user = $loan->user;

            if ($user->trashed() || ! $user->is_active || $user->email === '') {
                $skipped++;

                continue;
            }

            $kind = $loan->isOverdue() ? 'overdue' : 'due_soon';
            $sent[$kind]++;

            if ($dryRun || $loan->expires_at === null) {
                continue;
            }

            $user->notify(new LoanReminder(
                loanId: $loan->id,
                kind: $kind,
                bookTitle: $loan->book->title,
                dueAt: $loan->expires_at->toIso8601String(),
                daysLate: $loan->daysLate(),
                fine: $loan->lateFineAt(now()),
            ));

            $loan->forceFill(['last_reminded_at' => now()])->saveQuietly();
        }

        $this->info(($dryRun ? '[dry-run] ' : '')."Pengingat jatuh tempo: {$sent['due_soon']}, terlambat: {$sent['overdue']}, dilewati: {$skipped}.");

        return self::SUCCESS;
    }
}
