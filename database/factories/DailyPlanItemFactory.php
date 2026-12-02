<?php

namespace Database\Factories;

use App\Models\DailyPlan;
use App\Models\DailyPlanItem;
use App\Models\ProjectTask;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DailyPlanItem>
 */
class DailyPlanItemFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'daily_plan_id' => DailyPlan::factory(),
            'project_task_id' => ProjectTask::factory(),
            'user_id' => User::factory(),
            'sort_order' => 1,
        ];
    }
}
