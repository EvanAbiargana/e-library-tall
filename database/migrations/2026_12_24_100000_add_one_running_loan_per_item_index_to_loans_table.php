<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const INDEX = 'loans_one_active_loan_per_item';

    public function up(): void
    {
        // MySQL/MariaDB tidak punya partial index. Di sana aturan ini hanya dijaga aplikasi
        // (lockForUpdate di Book::claimFreeItem).
        if (! in_array(DB::getDriverName(), ['pgsql', 'sqlite'], true)) {
            return;
        }

        $duplicates = DB::table('loans')
            ->where('status', 'aktif')
            ->whereNull('returned_at')
            ->whereNotNull('book_item_id')
            ->groupBy('book_item_id')
            ->havingRaw('COUNT(*) > 1')
            ->pluck('book_item_id');

        if ($duplicates->isNotEmpty()) {
            throw new RuntimeException(
                'Ada eksemplar dengan lebih dari satu peminjaman aktif (book_item_id: '.$duplicates->implode(', ').'). '
                .'Selesaikan dulu data ini (kembalikan atau override salah satunya), lalu jalankan migrasi lagi.'
            );
        }

        // Satu eksemplar hanya boleh dipegang satu peminjaman yang belum dikembalikan
        DB::statement(
            'CREATE UNIQUE INDEX '.self::INDEX.' ON loans (book_item_id) '
            ."WHERE status = 'aktif' AND returned_at IS NULL AND book_item_id IS NOT NULL"
        );
    }

    public function down(): void
    {
        if (in_array(DB::getDriverName(), ['pgsql', 'sqlite'], true)) {
            DB::statement('DROP INDEX IF EXISTS '.self::INDEX);
        }
    }
};
