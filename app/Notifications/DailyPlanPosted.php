<?php

namespace App\Notifications;

use App\Models\DailyPlan;

class DailyPlanPosted extends AxisNotification
{
    public function __construct(public DailyPlan $plan, public int $itemCount) {}

    /**
     * @return array{kind: string, title: string, body: string, page: string, module_id?: int|null, task_id?: int|null}
     */
    public function summary(): array
    {
        return [
            'kind' => 'daily_plan_posted',
            'title' => 'Daily Plan posted',
            'body' => 'You have '.$this->itemCount.' '.($this->itemCount === 1 ? 'item' : 'items').' in the plan for '.$this->plan->plan_date->format('j M Y').'.',
            'page' => 'daily-plan',
        ];
    }
}
