<?php

namespace App\Models;

use App\Enums\TaskPriority;
use App\Enums\WorkStatus;
use Database\Factories\MainTaskFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A named group of products, created from the Main Task page.
 */
class MainTask extends Model
{
    /** @use HasFactory<MainTaskFactory> */
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = ['name', 'description', 'module_id', 'assigned_to_id', 'assigned_by_id', 'start_date', 'deadline', 'status', 'priority'];

    /**
     * Default attribute values (mirror the column defaults).
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'Not yet started',
        'priority' => 'Medium',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'start_date' => 'date',
        'deadline' => 'date',
        'status' => WorkStatus::class,
        'priority' => TaskPriority::class,
    ];

    /**
     * The product this main task belongs to. A product can hold many main tasks.
     *
     * @return BelongsTo<Module, $this>
     */
    public function module(): BelongsTo
    {
        return $this->belongsTo(Module::class);
    }

    /**
     * Tasks created inside this main task. They belong to it alone.
     *
     * @return HasMany<ProjectTask, $this>
     */
    public function tasks(): HasMany
    {
        return $this->hasMany(ProjectTask::class);
    }

    /**
     * When this main task or any task inside it last changed. Uses the preloaded tasks_max_updated_at when the query asked for it.
     */
    public function lastActivityAt(): ?Carbon
    {
        $latestTask = array_key_exists('tasks_max_updated_at', $this->attributes)
            ? $this->attributes['tasks_max_updated_at']
            : $this->tasks()->max('updated_at');

        return collect([$this->updated_at, $latestTask ? Carbon::parse($latestTask) : null])->filter()->max();
    }

    /**
     * Follow the tasks inside: Finished when every task is Finished, Not yet started when none has started, otherwise Processing.
     * A main task with no tasks keeps whatever status it has.
     *
     * @return bool Whether the status was changed
     */
    public function syncStatusFromTasks(): bool
    {
        $statuses = $this->tasks()->pluck('status')->map(fn ($status) => $status instanceof WorkStatus ? $status : WorkStatus::from($status));

        if ($statuses->isEmpty()) {
            return false;
        }

        $status = match (true) {
            $statuses->every(fn (WorkStatus $s) => $s === WorkStatus::Finished) => WorkStatus::Finished,
            $statuses->every(fn (WorkStatus $s) => $s === WorkStatus::NotStarted) => WorkStatus::NotStarted,
            default => WorkStatus::Processing,
        };

        if ($this->status === $status) {
            return false;
        }

        $this->status = $status;
        $this->save();

        return true;
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function assignedTo(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function assignedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by_id');
    }
}
