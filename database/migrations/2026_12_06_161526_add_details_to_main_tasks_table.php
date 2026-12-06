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
        Schema::table('main_tasks', function (Blueprint $table) {
            $table->text('description')->nullable()->after('name');
            $table->date('start_date')->nullable()->after('description');
            $table->date('deadline')->nullable()->after('start_date');
            $table->string('status')->default('Not yet started')->after('deadline');
            $table->string('priority')->default('Medium')->after('status');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('main_tasks', function (Blueprint $table) {
            $table->dropColumn(['description', 'start_date', 'deadline', 'status', 'priority']);
        });
    }
};
