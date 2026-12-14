<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('book_items', function (Blueprint $table) {
            $table->enum('condition', ['baru', 'baik', 'rusak_ringan', 'rusak_berat'])
                ->default('baru')
                ->after('status');
        });

        // Eksemplar lama sudah pernah dipakai, jadi dianggap baik. Yang berstatus rusak dianggap rusak berat.
        DB::table('book_items')->update(['condition' => 'baik']);
        DB::table('book_items')->where('status', 'rusak')->update(['condition' => 'rusak_berat']);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('book_items', function (Blueprint $table) {
            $table->dropColumn('condition');
        });
    }
};
