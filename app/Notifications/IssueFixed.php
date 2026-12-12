<?php

namespace App\Notifications;

use App\Models\TaskIssueNote;
use Illuminate\Support\Str;

class IssueFixed extends AxisNotification
{
    public function __construct(public TaskIssueNote $note, public ?string $fixedByName = null) {}

    /**
     * @return array{kind: string, title: string, body: string, page: string, module_id?: int|null, task_id?: int|null}
     */
    public function summary(): array
    {
        $task = $this->note->task;
        $fix = filled($this->note->resolution) ? ': '.Str::limit($this->note->resolution, 140) : '';

        return [
            'kind' => 'issue_fixed',
            'title' => 'Your issue was fixed on '.($task?->name ?? 'a task'),
            'body' => ($this->fixedByName ?? 'Someone').' updated it'.$fix,
            'page' => 'task',
            'module_id' => $task?->module_id,
            'task_id' => $task?->id,
        ];
    }
}
