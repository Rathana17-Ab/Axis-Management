<?php

namespace App\Console\Commands;

use App\Enums\WorkStatus;
use App\Models\ProjectTask;
use App\Notifications\TaskDeadlineReminder;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('notifications:deadlines')]
#[Description('Tell people about unfinished tasks due today, due tomorrow, or overdue since yesterday')]
class NotifyTaskDeadlines extends Command
{
    public function handle(): int
    {
        $sent = 0;

        foreach ([
            TaskDeadlineReminder::WHEN_TODAY => today(),
            TaskDeadlineReminder::WHEN_TOMORROW => today()->addDay(),
            TaskDeadlineReminder::WHEN_OVERDUE => today()->subDay(),
        ] as $when => $date) {
            ProjectTask::query()
                ->with(['employee', 'module'])
                ->whereNotNull('emp_id')
                ->where('status', '!=', WorkStatus::Finished)
                ->whereDate('deadline', $date)
                ->get()
                ->each(function (ProjectTask $task) use ($when, &$sent): void {
                    $task->employee?->notify(new TaskDeadlineReminder($task, $when));
                    $sent++;
                });
        }

        $this->info("Sent {$sent} reminder(s).");

        return self::SUCCESS;
    }
}
