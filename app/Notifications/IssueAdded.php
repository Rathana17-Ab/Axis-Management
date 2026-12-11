<?php

namespace App\Notifications;

use App\Models\TaskIssueNote;
use Illuminate\Support\Str;

class IssueAdded extends AxisNotification
{
    public function __construct(public TaskIssueNote $note) {}

    /**
     * @return array{kind: string, title: string, body: string, page: string, module_id?: int|null, task_id?: int|null}
     */
    public function summary(): array
    {
        $task = $this->note->task;

        return [
            'kind' => 'issue_added',
            'title' => 'Issue added on '.($task?->name ?? 'a task'),
            'body' => $this->note->author_name.': '.Str::limit((string) $this->note->encountered, 140),
            'page' => 'task',
            'module_id' => $task?->module_id,
            'task_id' => $task?->id,
        ];
    }
}
