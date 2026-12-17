<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('loans', function (Blueprint $table) {
            // Buku fisik yang dilaporkan hilang oleh peminjam: waktu dicatat hilang dan denda penggantiannya
            $table->timestamp('lost_at')->nullable()->after('returned_by');
            $table->unsignedInteger('fine_lost')->default(0)->after('fine_damage');
        });
    }

    public function down(): void
    {
        Schema::table('loans', function (Blueprint $table) {
            $table->dropColumn(['lost_at', 'fine_lost']);
        });
    }
};
