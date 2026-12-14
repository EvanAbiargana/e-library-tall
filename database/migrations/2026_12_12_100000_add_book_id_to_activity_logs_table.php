<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('activity_logs', function (Blueprint $table) {
            $table->foreignId('book_id')->nullable()->after('user_id')
                ->constrained()->nullOnDelete();
            $table->index(['activity', 'created_at']);
        });

        $this->backfillReadLogs();
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('activity_logs', function (Blueprint $table) {
            $table->dropIndex(['activity', 'created_at']);
            $table->dropConstrainedForeignId('book_id');
        });
    }

    /**
     * Catatan "read_book" lama hanya berisi judul di keterangannya
     * ("Membaca buku: <judul>"). Cocokkan dengan judul buku yang ada
     * supaya statistik membaca per buku juga mencakup data lama.
     */
    private function backfillReadLogs(): void
    {
        $bookIds = DB::table('books')->pluck('id', 'title');

        DB::table('activity_logs')
            ->where('activity', 'read_book')
            ->whereNull('book_id')
            ->orderBy('id')
            ->each(function ($log) use ($bookIds) {
                $bookId = $bookIds[Str::after((string) $log->description, 'Membaca buku: ')] ?? null;

                if ($bookId) {
                    DB::table('activity_logs')->where('id', $log->id)->update(['book_id' => $bookId]);
                }
            });
    }
};
