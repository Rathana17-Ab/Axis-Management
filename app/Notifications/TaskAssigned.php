<?php

namespace App\Notifications;

use App\Models\ProjectTask;

class TaskAssigned extends AxisNotification
{
    public function __construct(public ProjectTask $task, public ?string $assignedByName = null) {}

    /**
     * @return array{kind: string, title: string, body: string, page: string, module_id?: int|null, task_id?: int|null}
     */
    public function summary(): array
    {
        $body = $this->task->name.' · '.($this->task->module?->name ?? 'No product');

        if ($this->assignedByName !== null) {
            $body .= ' — assigned by '.$this->assignedByName;
        }

        if ($this->task->deadline !== null) {
            $body .= ' · due '.$this->task->deadline->format('j M Y');
        }

        return [
            'kind' => 'task_assigned',
            'title' => 'New task assigned to you',
            'body' => $body,
            'page' => 'task',
            'module_id' => $this->task->module_id,
            'task_id' => $this->task->id,
        ];
    }
}
