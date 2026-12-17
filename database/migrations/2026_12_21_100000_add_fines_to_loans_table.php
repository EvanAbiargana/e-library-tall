<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Denda dicatat saat buku fisik dikembalikan: fine_late (terlambat) dan fine_damage (rusak),
     * dalam rupiah. Nilai 0 berarti tidak ada denda. Lunas dicatat di fine_paid_at.
     */
    public function up(): void
    {
        Schema::table('loans', function (Blueprint $table) {
            $table->unsignedInteger('fine_late')->default(0)->after('returned_by');
            $table->unsignedInteger('fine_damage')->default(0)->after('fine_late');
            $table->timestamp('fine_paid_at')->nullable()->after('fine_damage');
            $table->foreignId('fine_paid_by')->nullable()->after('fine_paid_at')
                ->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('loans', function (Blueprint $table) {
            $table->dropConstrainedForeignId('fine_paid_by');
            $table->dropColumn(['fine_late', 'fine_damage', 'fine_paid_at']);
        });
    }
};
