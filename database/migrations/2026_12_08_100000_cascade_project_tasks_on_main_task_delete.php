<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Deleting a main task removes its tasks, whichever way it is deleted, instead of leaving them without one.
     */
    public function up(): void
    {
        Schema::table('project_tasks', function (Blueprint $table) {
            $table->dropForeign(['main_task_id']);
            $table->foreign('main_task_id')->references('id')->on('main_tasks')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('project_tasks', function (Blueprint $table) {
            $table->dropForeign(['main_task_id']);
            $table->foreign('main_task_id')->references('id')->on('main_tasks')->nullOnDelete();
        });
    }
};
