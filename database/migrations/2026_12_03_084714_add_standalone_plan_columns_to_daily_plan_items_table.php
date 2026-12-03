<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A plan item may now stand alone: it belongs only to its Daily Plan and has no task behind it.
     */
    public function up(): void
    {
        Schema::table('daily_plan_items', function (Blueprint $table): void {
            $table->foreignId('project_task_id')->nullable()->change();
            $table->string('title')->nullable()->after('user_id');
            $table->text('description')->nullable()->after('title');
            $table->foreignId('assigned_by_id')->nullable()->after('description')->constrained('users')->nullOnDelete();
            $table->date('start_date')->nullable()->after('assigned_by_id');
            $table->date('deadline')->nullable()->after('start_date');
            $table->decimal('est_hours', 8, 2)->nullable()->after('deadline');
            $table->text('issue_encountered')->nullable()->after('est_hours');
            $table->text('issue_resolution')->nullable()->after('issue_encountered');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('daily_plan_items')->whereNull('project_task_id')->delete();

        Schema::table('daily_plan_items', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('assigned_by_id');
            $table->dropColumn(['title', 'description', 'start_date', 'deadline', 'est_hours', 'issue_encountered', 'issue_resolution']);
            $table->foreignId('project_task_id')->nullable(false)->change();
        });
    }
};
