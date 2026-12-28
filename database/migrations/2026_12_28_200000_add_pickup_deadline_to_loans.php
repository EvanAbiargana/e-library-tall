<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('loans', function (Blueprint $table) {
            $table->timestamp('pickup_deadline')->nullable();
        });

        // Pinjaman yang sedang menunggu diambil diberi tenggang penuh sejak migrasi dijalankan
        DB::table('loans')->where('status', 'aktif')->whereNotNull('book_item_id')->whereNull('handed_over_at')
            ->update(['pickup_deadline' => now()->addWeekdays((int) config('library.pickup_days'))->endOfDay()]);
    }

    public function down(): void
    {
        Schema::table('loans', function (Blueprint $table) {
            $table->dropColumn('pickup_deadline');
        });
    }
};
