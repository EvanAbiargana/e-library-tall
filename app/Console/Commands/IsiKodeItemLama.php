<?php

namespace App\Console\Commands;

use App\Models\BookItem;
use App\Models\Loan;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

class IsiKodeItemLama extends Command
{
    protected $signature = 'data:isi-kode-item {--dry-run : Hanya tampilkan hasilnya, tanpa menyimpan}';

    protected $description = 'Isi kode item untuk peminjaman lama (aktif/kadaluarsa) yang belum punya eksemplar';

    public function handle(): int
    {
        $loans = Loan::with('book')
            ->whereNull('book_item_id')
            ->whereIn('status', ['aktif', 'kadaluarsa'])
            ->whereNotNull('approved_at')
            ->whereNotNull('expires_at')
            ->orderBy('approved_at')
            ->orderBy('id')
            ->get();

        $filled = 0;
        $overlap = 0;
        $skipped = 0;

        DB::beginTransaction();

        try {
            foreach ($loans as $loan) {
                $item = $this->freeItemFor($loan);

                // Riwayat lama: boleh tumpang tindih. Peminjaman yang masih aktif tidak boleh.
                if (! $item && $loan->status === 'kadaluarsa') {
                    $item = $loan->book->items()->usable()->orderBy('id')->first();

                    if ($item) {
                        $overlap++;
                    }
                }

                if (! $item) {
                    $skipped++;

                    continue;
                }

                $loan->update(['book_item_id' => $item->id]);
                $filled++;
            }

            if ($this->option('dry-run')) {
                DB::rollBack();
            } else {
                DB::commit();
            }
        } catch (Throwable $e) {
            DB::rollBack();
            $this->error('Gagal: '.$e->getMessage());

            return self::FAILURE;
        }

        $this->info("{$filled} peminjaman diisi kode item ({$overlap} memakai eksemplar yang jadwalnya tumpang tindih).");

        if ($skipped > 0) {
            $this->warn("{$skipped} peminjaman dilewati (buku belum punya eksemplar, atau semua eksemplar sedang terpakai).");
        }

        if ($this->option('dry-run')) {
            $this->comment('Mode simulasi: tidak ada yang disimpan.');
        }

        return self::SUCCESS;
    }

    /**
     * Eksemplar layak pinjam milik buku itu yang jadwalnya tidak bentrok
     * dengan peminjaman lain yang memakai eksemplar yang sama.
     */
    private function freeItemFor(Loan $loan): ?BookItem
    {
        return $loan->book->items()
            ->usable()
            ->orderBy('id')
            ->whereDoesntHave('loans', fn ($other) => $other
                ->whereIn('status', ['aktif', 'kadaluarsa'])
                ->where('approved_at', '<', $loan->expires_at)
                ->where('expires_at', '>', $loan->approved_at))
            ->first();
    }
}
