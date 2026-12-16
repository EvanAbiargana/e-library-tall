<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Buku, eksemplar, dan user tidak lagi dihapus sungguhan: kolom deleted_at
     * menandai mereka "terhapus" sehingga riwayat peminjaman tetap utuh.
     */
    public function up(): void
    {
        foreach (['books', 'book_items', 'users'] as $table) {
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->softDeletes();
            });
        }
    }

    public function down(): void
    {
        foreach (['books', 'book_items', 'users'] as $table) {
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->dropSoftDeletes();
            });
        }
    }
};
