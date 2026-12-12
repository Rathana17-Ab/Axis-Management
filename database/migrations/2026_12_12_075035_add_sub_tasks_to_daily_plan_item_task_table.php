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
        Schema::table('daily_plan_item_task', function (Blueprint $table): void {
            $table->text('sub_tasks')->nullable()->after('project_task_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('daily_plan_item_task', function (Blueprint $table): void {
            $table->dropColumn('sub_tasks');
        });
    }
};
