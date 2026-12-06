<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations. A main task points at its product, so one product can hold many main tasks.
     */
    public function up(): void
    {
        Schema::table('main_tasks', function (Blueprint $table) {
            $table->foreignId('module_id')->nullable()->after('name')->constrained('modules')->nullOnDelete();
        });

        DB::table('modules')->whereNotNull('main_task_id')->get(['id', 'main_task_id'])->each(function (object $module): void {
            DB::table('main_tasks')->where('id', $module->main_task_id)->update(['module_id' => $module->id]);
        });

        Schema::table('modules', function (Blueprint $table) {
            $table->dropConstrainedForeignId('main_task_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('modules', function (Blueprint $table) {
            $table->foreignId('main_task_id')->nullable()->after('project_id')->constrained('main_tasks')->nullOnDelete();
        });

        Schema::table('main_tasks', function (Blueprint $table) {
            $table->dropConstrainedForeignId('module_id');
        });
    }
};
