<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_opnames', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            // Kosong berarti seluruh perpustakaan
            $table->string('location')->nullable();
            $table->string('status')->default('berjalan'); // berjalan, selesai
            $table->text('notes')->nullable();
            $table->foreignId('started_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('started_at');
            $table->foreignId('finished_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
            $table->index('status');
        });

        Schema::create('stock_opname_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stock_opname_id')->constrained()->cascadeOnDelete();
            $table->foreignId('book_item_id')->constrained()->cascadeOnDelete();
            // false: eksemplar yang dipindai padahal tidak ada di daftar awal (lokasi lain, status hilang)
            $table->boolean('expected')->default(true);
            $table->timestamp('scanned_at')->nullable();
            $table->foreignId('scanned_by')->nullable()->constrained('users')->nullOnDelete();
            // Hasil akhir yang dibekukan saat opname selesai: found, on_loan, missing, unexpected
            $table->string('result')->nullable();
            $table->timestamps();
            $table->unique(['stock_opname_id', 'book_item_id']);
            $table->index(['stock_opname_id', 'result']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_opname_items');
        Schema::dropIfExists('stock_opnames');
    }
};
