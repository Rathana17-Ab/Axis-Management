<?php

namespace App\Models;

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

    public const SCOPE_ALL = 'all';

    public const SCOPE_PLANS = 'plans';

    public const SCOPE_TASKS = 'tasks';

    /**
     * The whole day written as one report: grouped by department, then by person.
     */
    public const SCOPE_REPORT = 'report';

    public const REPORT_GREETING = 'Dear bong please check activity plan:';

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
     * The same message as plain text (no HTML tags), for pasting into any Telegram chat by hand.
     */
    public function toPlainTelegramText(string $scope = self::SCOPE_ALL, ?int $itemId = null): string
    {
        return html_entity_decode(strip_tags($this->toTelegramMessage($scope, $itemId)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    /**
     * The plan as a Telegram HTML message, grouped by product and kept within Telegram's length limit.
     * The scope picks what is listed: everything, only the plans that live in the Daily Plan, or only the tasks.
     * With an item id, only that one plan or task is listed.
     */
    public function toTelegramMessage(string $scope = self::SCOPE_ALL, ?int $itemId = null): string
    {
        $this->loadMissing(['items.assignee.departmentRecord', 'items.assignedBy', 'items.product', 'items.task.assignedBy', 'items.task.module.project']);

        if ($scope === self::SCOPE_REPORT && $itemId === null) {
            return $this->toReportMessage();
        }

        // One row on its own: only that plan or task is listed, whatever list it was sent from.
        if ($itemId !== null) {
            $scope = $this->items->firstWhere('id', $itemId)?->isStandalone() ? self::SCOPE_PLANS : self::SCOPE_TASKS;
        }

        // Who assigned each task differs from row to row, so every row names its own assigner instead of the header.
        $header = ['<b>Daily Plan — '.$this->plan_date->format('D j M Y').'</b>'];

        $plansOnly = $scope === self::SCOPE_PLANS;
        $items = match ($scope) {
            self::SCOPE_PLANS => $this->items->filter(fn (DailyPlanItem $item): bool => $item->isStandalone())->values(),
            self::SCOPE_TASKS => $this->items->reject(fn (DailyPlanItem $item): bool => $item->isStandalone())->values(),
            default => $this->items,
        };
        if ($itemId !== null) {
            $items = $items->where('id', $itemId)->values();
        }

        $peopleCount = $items->pluck('user_id')->filter()->unique()->count();
        $footer = 'Total: '.$this->countLabel($items->count(), $plansOnly ? 'plan' : 'task').' · '.$this->countLabel($peopleCount, 'person', 'people');

        /** @var list<array{text: string, isTask: bool}> $lines */
        $lines = [];
        $number = 0;
        [$standaloneItems, $taskItems] = $items->partition(fn (DailyPlanItem $item): bool => $item->isStandalone());

        foreach ($taskItems->groupBy(fn (DailyPlanItem $item): int => (int) $item->task->module_id) as $moduleItems) {
            $module = $moduleItems->first()->task->module;
            $projectName = $module->project?->name;
            $lines[] = ['text' => '', 'isTask' => false];
            $lines[] = [
                'text' => '<b>'.$this->escape($module->name).'</b>'.($projectName ? ' ('.$this->escape($projectName).')' : ''),
                'isTask' => false,
            ];

            foreach ($moduleItems as $item) {
                $number++;
                $lines[] = ['text' => $this->itemLine($number, $item), 'isTask' => true];
            }
        }

        if ($standaloneItems->isNotEmpty()) {
            $lines[] = ['text' => '', 'isTask' => false];
            $lines[] = ['text' => $plansOnly ? '<b>Plans</b>' : '<b>Other plans</b>', 'isTask' => false];

            foreach ($standaloneItems as $item) {
                $number++;
                $lines[] = ['text' => $this->itemLine($number, $item), 'isTask' => true];
            }
        }

        if ($lines === []) {
            $lines[] = ['text' => '', 'isTask' => false];
            $lines[] = ['text' => $plansOnly ? 'No plans planned.' : 'No tasks planned.', 'isTask' => false];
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
     * The whole day as one report: a greeting, then each department's people with their products, plans and sub tasks.
     * A plan written in the Daily Plan may name its own department; otherwise the person's department is used.
     */
    private function toReportMessage(): string
    {
        $greeting = self::REPORT_GREETING;
        $date = $this->plan_date->format('d-M-Y');

        /** @var array<string, array<string, list<string>>> $departments department => person => lines */
        $departments = [];
        foreach ($this->items as $item) {
            $department = $this->reportDepartment($item);
            $person = $item->assignee?->name ?? 'Unassigned';

            if ($item->isStandalone() && preg_match('/^(Dear\s.+)$/mi', (string) $item->telegram_message, $match)) {
                $greeting = trim($match[1]);
            }

            foreach ($this->reportLines($item) as $line) {
                $departments[$department][$person][] = $line;
            }
        }

        $blocks = [];
        foreach ($departments as $department => $people) {
            $lines = [$department.' on '.$date, ''];
            $number = 0;
            foreach ($people as $person => $personLines) {
                $number++;
                $lines[] = $number.'. '.$person;
                array_push($lines, ...$personLines);
                $lines[] = '';
            }
            $blocks[] = rtrim(implode('
', $lines));
        }

        // The first department sits right under the greeting, on the next line.
        $blocks[0] = $greeting.(isset($blocks[0]) ? "\n".$blocks[0] : '');

        $blocks[] = 'Thank you';
        $message = implode('

', $blocks);

        if (mb_strlen($message) > self::TELEGRAM_MESSAGE_LIMIT) {
            $message = rtrim(mb_substr($message, 0, self::TELEGRAM_MESSAGE_LIMIT - 40)).'
…more in AXIS.';
        }

        return $this->escape($message);
    }

    /**
     * "ERP & Website team": the department a plan names for itself (a "Department:" line or an "X team on <date>" line), else the assignee's, else just "Team".
     */
    private function reportDepartment(DailyPlanItem $item): string
    {
        $name = null;
        if ($item->isStandalone() && preg_match('/^Department:\s*(.+)$/mi', (string) $item->telegram_message, $match)) {
            $name = trim($match[1]);
        } elseif ($item->isStandalone() && preg_match('/^(.+?)\s+team on\s+\S.*$/mi', (string) $item->telegram_message, $match)) {
            $name = trim($match[1]);
        }
        $name ??= $item->assignee?->departmentRecord?->name ?? $item->assignee?->department;

        return filled($name) ? trim((string) $name).' team' : 'Team';
    }

    /**
     * The report lines of one row: "• Product : name", then its details. A task carries the same details as when it is sent on its own
     * (who assigned it, priority, due date and description); a plan written in the Daily Plan lists its sub tasks.
     *
     * @return list<string>
     */
    private function reportLines(DailyPlanItem $item): array
    {
        $task = $item->task;
        $product = $task !== null ? $task->module?->name : $item->product?->name;
        $name = trim((string) ($task?->name ?? $item->title));
        $lines = ['• '.(filled($product) ? $product.' : ' : '').$name];

        if ($task === null) {
            foreach ($this->otherTasks($item) as $subTask) {
                $lines[] = '  - '.$subTask;
            }

            return $lines;
        }

        $lines[] = '  - Assigned by: '.($task->assignedBy?->name ?? 'Not recorded');
        $lines[] = '  - Priority: '.$task->priority->value;

        if ($task->deadline !== null) {
            $lines[] = '  - Due: '.$task->deadline->format('j M');
        }

        $descriptionLines = collect(preg_split('/\R/u', (string) $task->description) ?: [])
            ->map(fn (string $line): string => trim((string) preg_replace('/^[*\-•]\s*/u', '', trim($line))))
            ->filter()->values()->all();

        foreach ($descriptionLines as $index => $descriptionLine) {
            $lines[] = '  - '.($index === 0 ? 'Description: ' : '').$descriptionLine;
        }

        return $lines;
    }

    /**
     * One numbered task line with its assignee, metadata, and description.
     */
    private function itemLine(int $number, DailyPlanItem $item): string
    {
        $task = $item->task;

        // A plan written out by hand is posted as typed (as plain text), instead of the generated line.
        if ($item->isStandalone() && filled($item->telegram_message)) {
            $rawLines = array_map(fn (string $line): string => $this->escape(rtrim($line)), preg_split('/\R/', trim((string) $item->telegram_message)) ?: []);

            return '  '.$number.'. '.implode("\n      ", $rawLines);
        }

        $indent = '      ';
        $line = '  '.$number.'. '.$this->escape($task?->name ?? (string) $item->title);
        $assigner = $task !== null ? $task->assignedBy : $item->assignedBy;
        $line .= "\n".$indent.'- Assigned by: '.$this->escape($assigner?->name ?? 'Not recorded');
        $line .= "\n".$indent.'- Assignee: '.$this->escape($item->assignee?->name ?? 'Unassigned');

        if ($task !== null) {
            $line .= "\n".$indent.'- Priority: '.$task->priority->value;
        }

        $deadline = $task?->deadline ?? $item->deadline;
        if ($deadline !== null) {
            $line .= "\n".$indent.'- Due: '.$deadline->format('j M');
        }

        if ($task !== null && filled($task->description)) {
            $descriptionLines = array_values(array_filter(
                array_map(
                    fn (string $descriptionLine): string => trim((string) preg_replace('/^[*\-•]\s*/u', '', trim($descriptionLine))),
                    preg_split('/\R/u', trim($task->description)) ?: [],
                ),
                fn (string $descriptionLine): bool => $descriptionLine !== '',
            ));

            if ($descriptionLines !== []) {
                $line .= "\n".$indent.'- Description: '.$this->escape(array_shift($descriptionLines));

                foreach ($descriptionLines as $descriptionLine) {
                    $line .= "\n".$indent.'- '.$this->escape($descriptionLine);
                }
            }
        }

        foreach ($this->otherTasks($item) as $otherTask) {
            $line .= "\n".$indent.'- '.$this->escape($otherTask);
        }

        return $line;
    }

    /**
     * The other tasks of a plan that lives only in the Daily Plan: one per line of its description.
     * Older plans also kept the plan name as the first line, which is not an other task.
     *
     * @return list<string>
     */
    private function otherTasks(DailyPlanItem $item): array
    {
        if (! $item->isStandalone()) {
            return [];
        }

        $lines = collect(preg_split('/\R/', (string) $item->description) ?: [])
            ->map(fn (string $line): string => trim((string) preg_replace('/^[*\-]\s*/', '', trim($line))))
            ->filter()
            ->values();

        if ($lines->first() === trim((string) $item->title)) {
            $lines->shift();
        }

        return $lines->values()->all();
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
