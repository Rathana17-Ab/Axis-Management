<?php

namespace App\Notifications;

use App\Models\ProjectTask;

class TaskDeadlineReminder extends AxisNotification
{
    public const WHEN_TODAY = 'today';

    public const WHEN_TOMORROW = 'tomorrow';

    public const WHEN_OVERDUE = 'overdue';

    /**
     * @param  'today'|'tomorrow'|'overdue'  $when
     */
    public function __construct(public ProjectTask $task, public string $when) {}

    /**
     * @return array{kind: string, title: string, body: string, page: string, module_id?: int|null, task_id?: int|null}
     */
    public function summary(): array
    {
        $title = match ($this->when) {
            self::WHEN_TODAY => 'Task due today',
            self::WHEN_TOMORROW => 'Task due tomorrow',
            default => 'Task is overdue',
        };

        return [
            'kind' => 'task_deadline',
            'title' => $title,
            'body' => $this->task->name.' · '.($this->task->module?->name ?? 'No product').' · due '.$this->task->deadline?->format('j M Y'),
            'page' => 'task',
            'module_id' => $this->task->module_id,
            'task_id' => $this->task->id,
        ];
    }
}
