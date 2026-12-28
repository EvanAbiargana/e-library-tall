<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reservations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('book_id')->constrained()->cascadeOnDelete();
            $table->string('format', 10);
            $table->timestamp('hold_until')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'book_id', 'format']);
        });

        Schema::table('loans', function (Blueprint $table) {
            $table->unsignedTinyInteger('renew_count')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('loans', function (Blueprint $table) {
            $table->dropColumn('renew_count');
        });

        Schema::dropIfExists('reservations');
    }
};
