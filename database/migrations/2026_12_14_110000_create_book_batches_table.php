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
        Schema::create('book_batches', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->date('purchased_at');
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        // Nullable: eksemplar lama belum punya batch dan bisa diisi belakangan.
        Schema::table('book_items', function (Blueprint $table) {
            $table->foreignId('batch_id')->nullable()->after('book_id')
                ->constrained('book_batches')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('book_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('batch_id');
        });

        Schema::dropIfExists('book_batches');
    }
};
