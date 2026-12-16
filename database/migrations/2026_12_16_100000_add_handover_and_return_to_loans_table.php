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
        Schema::table('loans', function (Blueprint $table) {
            $table->timestamp('handed_over_at')->nullable()->after('expires_at');
            $table->foreignId('handed_over_by')->nullable()->after('handed_over_at')
                ->constrained('users')->nullOnDelete();
            $table->timestamp('returned_at')->nullable()->after('handed_over_by');
            $table->foreignId('returned_by')->nullable()->after('returned_at')
                ->constrained('users')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('loans', function (Blueprint $table) {
            $table->dropConstrainedForeignId('returned_by');
            $table->dropConstrainedForeignId('handed_over_by');
            $table->dropColumn(['returned_at', 'handed_over_at']);
        });
    }
};
