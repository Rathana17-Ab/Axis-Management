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
            'project_task_id' => null,
            'title' => fake()->sentence(3),
            'user_id' => User::factory(),
            'sort_order' => 1,
        ];
    }

    /**
     * A row saved before the Daily Plan was limited to stand-alone plans: it points at a product task.
     */
    public function forTask(?ProjectTask $task = null): static
    {
        return $this->state(fn (): array => [
            'project_task_id' => $task ?? ProjectTask::factory(),
            'title' => null,
        ]);
    }
}
