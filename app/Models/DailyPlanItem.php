<?php

namespace App\Models;

use Database\Factories\DailyPlanItemFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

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
