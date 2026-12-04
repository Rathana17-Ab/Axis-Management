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
        Schema::table('daily_plan_items', function (Blueprint $table): void {
            $table->foreignId('product_id')->nullable()->after('user_id')->constrained('projects')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('daily_plan_items', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('product_id');
        });
    }
};
