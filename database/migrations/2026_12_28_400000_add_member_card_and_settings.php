<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('member_no', 30)->nullable()->unique();
            $table->string('class_name', 30)->nullable();
            $table->string('member_type', 10)->default('siswa');
        });

        Schema::create('settings', function (Blueprint $table) {
            $table->string('key')->primary();
            $table->text('value');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('settings');

        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['member_no']);
            $table->dropColumn(['member_no', 'class_name', 'member_type']);
        });
    }
};
