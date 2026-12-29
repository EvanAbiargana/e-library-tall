<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('books', function (Blueprint $table) {
            $table->string('ddc', 20)->nullable()->index();
            $table->string('call_number', 50)->nullable();
        });

        Schema::create('visits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamp('visited_at')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('visits');

        Schema::table('books', function (Blueprint $table) {
            $table->dropIndex(['ddc']);
            $table->dropColumn(['ddc', 'call_number']);
        });
    }
};
