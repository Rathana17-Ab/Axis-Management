<?php

namespace App\Http\Resources;

use App\Models\MainTask;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin MainTask
 */
class MainTaskResource extends JsonResource
{
    /**
     * Main task as consumed by the Axis workspace JS.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'description' => $this->description,
            'startDate' => $this->start_date?->toDateString(),
            'deadline' => $this->deadline?->toDateString(),
            'status' => $this->status->value,
            'priority' => $this->priority->value,
            'assignedToId' => $this->assigned_to_id,
            'assignedTo' => $this->assignedTo?->name,
            'assignedById' => $this->assigned_by_id,
            'assignedBy' => $this->assignedBy?->name,
            'updatedAt' => $this->lastActivityAt()?->toIso8601String(),
            'productIds' => $this->module_id ? [$this->module_id] : [],
        ];
    }
}
