<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('books', function (Blueprint $table) {
            $table->unsignedSmallInteger('digital_slots')->default(3);
        });

        Schema::table('loans', function (Blueprint $table) {
            $table->string('format', 10)->default('fisik');
            $table->index(['book_id', 'format', 'status']);
        });

        // Data lama: pinjaman tanpa eksemplar atas buku digital murni adalah pinjaman digital
        DB::table('loans')->whereNull('book_item_id')
            ->whereIn('book_id', DB::table('books')->where('type', 'digital')->select('id'))
            ->update(['format' => 'digital']);
    }

    public function down(): void
    {
        Schema::table('loans', function (Blueprint $table) {
            $table->dropIndex(['book_id', 'format', 'status']);
            $table->dropColumn('format');
        });

        Schema::table('books', function (Blueprint $table) {
            $table->dropColumn('digital_slots');
        });
    }
};
