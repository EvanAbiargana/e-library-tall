<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Teks bebas, misalnya "Rak A2, baris 3". Nullable: eksemplar lama belum punya lokasi.
        Schema::table('book_items', function (Blueprint $table) {
            $table->string('location', 100)->nullable()->after('condition');
        });

        Schema::table('book_item_logs', function (Blueprint $table) {
            $table->string('from_location', 100)->nullable()->after('to_status');
            $table->string('to_location', 100)->nullable()->after('from_location');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('book_item_logs', function (Blueprint $table) {
            $table->dropColumn(['from_location', 'to_location']);
        });

        Schema::table('book_items', function (Blueprint $table) {
            $table->dropColumn('location');
        });
    }
};
