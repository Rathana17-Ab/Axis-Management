<?php

namespace App\Models;

use App\Enums\TaskPriority;
use App\Enums\TelegramDeliveryStatus;
use Database\Factories\DailyPlanFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DailyPlan extends Model
{
    /** @use HasFactory<DailyPlanFactory> */
    use HasFactory;

    /**
     * Telegram rejects message text longer than this many characters.
     */
    public const TELEGRAM_MESSAGE_LIMIT = 4096;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'plan_date',
        'created_by_id',
        'telegram_status',
        'telegram_message_id',
        'telegram_error',
        'telegram_sent_at',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'plan_date' => 'date',
        'telegram_status' => TelegramDeliveryStatus::class,
        'telegram_message_id' => 'integer',
        'telegram_sent_at' => 'datetime',
    ];

    /**
     * The tasks assigned in this plan, in the order the leader arranged them.
     */
    public function items(): HasMany
    {
        return $this->hasMany(DailyPlanItem::class)->orderBy('sort_order')->orderBy('id');
    }

    /**
     * The leader who saved the plan.
     */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_id');
    }

    /**
     * The plan as a Telegram HTML message, grouped by product and kept within Telegram's length limit.
     */
    public function toTelegramMessage(): string
    {
        $this->loadMissing(['createdBy', 'items.assignee', 'items.task.module.project']);

        $header = ['📋 <b>Daily Plan — '.$this->plan_date->format('D j M Y').'</b>'];
        if ($this->createdBy !== null) {
            $header[] = 'Assigned by: '.$this->escape($this->createdBy->name);
        }

        $peopleCount = $this->items->pluck('user_id')->filter()->unique()->count();
        $footer = 'Total: '.$this->countLabel($this->items->count(), 'task').' · '.$this->countLabel($peopleCount, 'person', 'people');

        /** @var list<array{text: string, isTask: bool}> $lines */
        $lines = [];
        $number = 0;
        [$standaloneItems, $taskItems] = $this->items->partition(fn (DailyPlanItem $item): bool => $item->isStandalone());

        foreach ($taskItems->groupBy(fn (DailyPlanItem $item): int => (int) $item->task->module_id) as $moduleItems) {
            $module = $moduleItems->first()->task->module;
            $projectName = $module->project?->name;
            $lines[] = ['text' => '', 'isTask' => false];
            $lines[] = [
                'text' => '🔹 <b>'.$this->escape($module->name).'</b>'.($projectName ? ' ('.$this->escape($projectName).')' : ''),
                'isTask' => false,
            ];

            foreach ($moduleItems as $item) {
                $number++;
                $lines[] = ['text' => $this->itemLine($number, $item), 'isTask' => true];
            }
        }

        if ($standaloneItems->isNotEmpty()) {
            $lines[] = ['text' => '', 'isTask' => false];
            $lines[] = ['text' => '🔹 <b>Other plans</b>', 'isTask' => false];

            foreach ($standaloneItems as $item) {
                $number++;
                $lines[] = ['text' => $this->itemLine($number, $item), 'isTask' => true];
            }
        }

        if ($lines === []) {
            $lines[] = ['text' => '', 'isTask' => false];
            $lines[] = ['text' => 'No tasks planned.', 'isTask' => false];
        }

        $hiddenTasks = 0;
        $message = $this->composeMessage($header, $lines, $footer, $hiddenTasks);
        while (mb_strlen($message) > self::TELEGRAM_MESSAGE_LIMIT && $lines !== []) {
            if (array_pop($lines)['isTask']) {
                $hiddenTasks++;
            }
            $message = $this->composeMessage($header, $lines, $footer, $hiddenTasks);
        }

        return $message;
    }

    /**
     * One numbered task line: name, person, priority and deadline.
     */
    private function itemLine(int $number, DailyPlanItem $item): string
    {
        $task = $item->task;
        $details = [$this->escape($item->assignee?->name ?? 'Unassigned')];

        if ($task !== null) {
            $priorityIcon = match ($task->priority) {
                TaskPriority::High => '🔴',
                TaskPriority::Medium => '🟡',
                TaskPriority::Low => '🟢',
            };
            $details[] = $priorityIcon.' '.$task->priority->value;
        }

        $deadline = $task?->deadline ?? $item->deadline;
        if ($deadline !== null) {
            $details[] = 'due '.$deadline->format('j M');
        }

        return '  '.$number.'. '.$this->escape($task?->name ?? (string) $item->title).' — '.implode(' · ', $details);
    }

    /**
     * Join the message parts, noting how many tasks were left out to fit the limit.
     *
     * @param  list<string>  $header
     * @param  list<array{text: string, isTask: bool}>  $lines
     */
    private function composeMessage(array $header, array $lines, string $footer, int $hiddenTasks): string
    {
        $parts = [...$header, ...array_column($lines, 'text'), ''];
        if ($hiddenTasks > 0) {
            $parts[] = '…and '.$this->countLabel($hiddenTasks, 'more task').' in AXIS.';
        }
        $parts[] = $footer;

        return implode("\n", $parts);
    }

    /**
     * Escape text for Telegram's HTML parse mode.
     */
    private function escape(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    /**
     * "1 task", "3 tasks", "2 people".
     */
    private function countLabel(int $count, string $singular, ?string $plural = null): string
    {
        return $count.' '.($count === 1 ? $singular : ($plural ?? $singular.'s'));
    }
}
