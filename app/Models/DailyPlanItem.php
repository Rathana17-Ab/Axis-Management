<?php

namespace App\Models;

use Database\Factories\DailyPlanItemFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class DailyPlanItem extends Model
{
    /** @use HasFactory<DailyPlanItemFactory> */
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'daily_plan_id',
        'project_task_id',
        'product_id',
        'user_id',
        'title',
        'description',
        'telegram_message',
        'assigned_by_id',
        'start_date',
        'deadline',
        'est_hours',
        'issue_encountered',
        'issue_resolution',
        'sort_order',
        'in_team',
    ];

    /**
     * The attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'deadline' => 'date',
            'est_hours' => 'float',
            'in_team' => 'boolean',
        ];
    }

    /**
     * Whether this item stands alone in the Daily Plan, with no task behind it.
     */
    public function isStandalone(): bool
    {
        return $this->project_task_id === null;
    }

    /**
     * The leader who gave this standalone plan out.
     */
    public function assignedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by_id');
    }

    /**
     * The plan this assignment belongs to.
     */
    public function dailyPlan(): BelongsTo
    {
        return $this->belongsTo(DailyPlan::class);
    }

    /**
     * The task being worked on that day.
     */
    public function task(): BelongsTo
    {
        return $this->belongsTo(ProjectTask::class, 'project_task_id');
    }

    /**
     * The real tasks (from Main task) added to this plan.
     *
     * @return BelongsToMany<ProjectTask, $this>
     */
    public function tasks(): BelongsToMany
    {
        return $this->belongsToMany(ProjectTask::class, 'daily_plan_item_task')->withPivot('sub_tasks')->withTimestamps();
    }

    /**
     * The sub tasks written under one of this plan's tasks, one per line.
     *
     * @return list<string>
     */
    public function taskSubTasks(ProjectTask $task): array
    {
        $lines = preg_split('/\R/', (string) ($task->pivot?->sub_tasks ?? '')) ?: [];

        return array_values(array_filter(array_map('trim', $lines), fn (string $line): bool => $line !== ''));
    }

    /**
     * The product (module) this standalone plan belongs to.
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Module::class, 'product_id');
    }

    /**
     * Who works on the task that day.
     */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
