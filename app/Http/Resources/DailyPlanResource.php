<?php

namespace App\Http\Resources;

use App\Models\DailyPlan;
use App\Models\DailyPlanItem;
use App\Models\ProjectTask;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin DailyPlan
 */
class DailyPlanResource extends JsonResource
{
    /**
     * Transform the resource into the shape consumed by the Axis workspace JS.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'date' => $this->plan_date->toDateString(),
            'createdBy' => $this->createdBy?->name,
            'updatedAt' => $this->updated_at?->toIso8601String(),
            'telegram' => [
                'status' => $this->telegram_status?->value,
                'sentAt' => $this->telegram_sent_at?->toIso8601String(),
                'error' => $this->telegram_error,
            ],
            'items' => $this->items->map(fn (DailyPlanItem $item): array => [
                'id' => $item->id,
                'productId' => $item->product_id,
                'productName' => $item->product?->name,
                'userId' => $item->user_id,
                'assignee' => $item->assignee?->name,
                'inTeam' => $item->in_team,
                'tasks' => $item->tasks->map(fn (ProjectTask $task): array => [
                    'id' => $task->id,
                    'name' => $task->name,
                    'productName' => $task->module?->name,
                    'status' => $task->status->value,
                    'progress' => $task->progress,
                    'subTasks' => $item->taskSubTasks($task),
                ])->values(),
                'plan' => [
                    'title' => $item->title,
                    'description' => $item->description,
                    'telegramMessage' => $item->telegram_message,
                    'assignedById' => $item->assigned_by_id,
                    'startDate' => $item->start_date?->toDateString(),
                    'deadline' => $item->deadline?->toDateString(),
                    'estHours' => $item->est_hours,
                ],
            ])->values(),
        ];
    }
}
