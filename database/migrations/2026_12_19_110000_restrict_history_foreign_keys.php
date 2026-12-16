<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Kolom yang memegang riwayat: [tabel, kolom, tabel tujuan].
     *
     * @var list<array{0: string, 1: string, 2: string}>
     */
    private array $keys = [
        ['loans', 'user_id', 'users'],
        ['loans', 'book_id', 'books'],
        ['book_items', 'book_id', 'books'],
        ['book_item_logs', 'book_item_id', 'book_items'],
        ['books', 'category_id', 'categories'],
    ];

    /**
     * Sebelumnya menghapus induk ikut menghapus riwayatnya (cascade). Sekarang database
     * menolak penghapusan sungguhan selama masih ada riwayat, sebagai pengaman kedua
     * setelah soft delete.
     */
    public function up(): void
    {
        foreach ($this->keys as [$table, $column, $parent]) {
            Schema::table($table, function (Blueprint $blueprint) use ($column, $parent) {
                $blueprint->dropForeign([$column]);
                $blueprint->foreign($column)->references('id')->on($parent)->restrictOnDelete();
            });
        }
    }

    public function down(): void
    {
        foreach ($this->keys as [$table, $column, $parent]) {
            Schema::table($table, function (Blueprint $blueprint) use ($column, $parent) {
                $blueprint->dropForeign([$column]);
                $blueprint->foreign($column)->references('id')->on($parent)->cascadeOnDelete();
            });
        }
    }
};
