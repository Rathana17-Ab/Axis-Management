<?php

namespace App\Http\Resources;

use App\Models\DailyPlan;
use App\Models\DailyPlanItem;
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
                'taskId' => $item->project_task_id,
                'userId' => $item->user_id,
                'assignee' => $item->assignee?->name,
            ])->values(),
        ];
    }
}
