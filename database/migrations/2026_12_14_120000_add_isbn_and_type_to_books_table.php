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
        // Buku lama punya file dan eksemplar, jadi otomatis berjenis "keduanya" (perilaku tidak berubah).
        Schema::table('books', function (Blueprint $table) {
            $table->string('isbn', 13)->nullable()->unique()->after('author');
            $table->enum('type', ['fisik', 'digital', 'keduanya'])->default('keduanya')->after('isbn');
        });

        // Buku fisik tidak punya file, jadi kolom file harus boleh kosong.
        Schema::table('books', function (Blueprint $table) {
            $table->string('file_path')->nullable()->change();
        });

        $this->setFileTypeNullable(true);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('books')->whereNull('file_path')->update(['file_path' => '']);
        DB::table('books')->whereNull('file_type')->update(['file_type' => 'pdf']);

        Schema::table('books', function (Blueprint $table) {
            $table->string('file_path')->nullable(false)->change();
        });

        $this->setFileTypeNullable(false);

        Schema::table('books', function (Blueprint $table) {
            $table->dropUnique(['isbn']);
            $table->dropColumn(['isbn', 'type']);
        });
    }

    /**
     * Kolom enum tidak bisa diubah lewat ->change() di PostgreSQL, jadi memakai SQL langsung.
     * Pembatasan nilai ('pdf', 'epub') tetap dipertahankan.
     */
    private function setFileTypeNullable(bool $nullable): void
    {
        $null = $nullable ? 'NULL' : 'NOT NULL';

        match (DB::getDriverName()) {
            'pgsql' => DB::statement('ALTER TABLE books ALTER COLUMN file_type '.($nullable ? 'DROP' : 'SET').' NOT NULL'),
            'mysql', 'mariadb' => DB::statement("ALTER TABLE books MODIFY file_type ENUM('pdf', 'epub') {$null}"),
            default => Schema::table('books', function (Blueprint $table) use ($nullable) {
                $column = $table->enum('file_type', ['pdf', 'epub']);
                $nullable ? $column->nullable()->change() : $column->nullable(false)->change();
            }),
        };
    }
};
