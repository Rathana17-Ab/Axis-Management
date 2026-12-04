<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The Product picker lists modules (Axis Core System, Axis Sales, …), not top-level projects, so a plan's
 * product_id must point at the modules table. Pointing at projects rejected every module id except those
 * that happened to match a project id.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('daily_plan_items', function (Blueprint $table): void {
            $table->dropForeign(['product_id']);
        });

        // A value that is not a module id would make the new foreign key fail, so clear it first.
        DB::table('daily_plan_items')
            ->whereNotNull('product_id')
            ->whereNotIn('product_id', DB::table('modules')->select('id'))
            ->update(['product_id' => null]);

        Schema::table('daily_plan_items', function (Blueprint $table): void {
            $table->foreign('product_id')->references('id')->on('modules')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('daily_plan_items', function (Blueprint $table): void {
            $table->dropForeign(['product_id']);
        });

        Schema::table('daily_plan_items', function (Blueprint $table): void {
            $table->foreign('product_id')->references('id')->on('projects')->nullOnDelete();
        });
    }
};
