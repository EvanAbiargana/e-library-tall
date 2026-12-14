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
        Schema::create('book_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('book_id')->constrained()->cascadeOnDelete();
            $table->string('code')->unique();
            $table->enum('status', ['tersedia', 'rusak', 'hilang'])->default('tersedia');
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index(['book_id', 'status']);
        });

        Schema::table('loans', function (Blueprint $table) {
            $table->foreignId('book_item_id')->nullable()->after('book_id')
                ->constrained('book_items')->nullOnDelete();
        });

        $this->backfillExistingBooks();
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('loans', function (Blueprint $table) {
            $table->dropConstrainedForeignId('book_item_id');
        });

        Schema::dropIfExists('book_items');
    }

    /**
     * Data lama: setiap buku mendapat minimal 1 eksemplar. Kalau saat ini ada beberapa
     * peminjaman aktif untuk buku yang sama, dibuat eksemplar sebanyak itu supaya
     * setiap peminjaman aktif punya eksemplarnya sendiri.
     */
    private function backfillExistingBooks(): void
    {
        DB::table('books')->orderBy('id')->each(function ($book) {
            $activeLoanIds = DB::table('loans')
                ->where('book_id', $book->id)
                ->where('status', 'aktif')
                ->orderBy('id')
                ->pluck('id');

            $copies = max(1, $activeLoanIds->count());

            for ($number = 1; $number <= $copies; $number++) {
                $itemId = DB::table('book_items')->insertGetId([
                    'book_id' => $book->id,
                    'code' => sprintf('BK-%05d-%02d', $book->id, $number),
                    'status' => 'tersedia',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                $loanId = $activeLoanIds[$number - 1] ?? null;

                if ($loanId) {
                    DB::table('loans')->where('id', $loanId)->update(['book_item_id' => $itemId]);
                }
            }
        });
    }
};
