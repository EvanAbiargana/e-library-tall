<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Batch lama tidak punya data supplier dan harga, jadi kedua kolom boleh kosong.
     * unit_price adalah harga per eksemplar dalam rupiah (bilangan bulat).
     */
    public function up(): void
    {
        Schema::table('book_batches', function (Blueprint $table) {
            $table->string('supplier', 150)->nullable()->after('purchased_at');
            $table->unsignedBigInteger('unit_price')->nullable()->after('supplier');
        });
    }

    public function down(): void
    {
        Schema::table('book_batches', function (Blueprint $table) {
            $table->dropColumn(['supplier', 'unit_price']);
        });
    }
};
