<?php

namespace App\Models;

use App\Enums\TaskPriority;
use App\Enums\WorkStatus;
use Database\Factories\MainTaskFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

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
     * Mark the main task Finished once every task inside it is Finished. A main task with no tasks is left alone.
     *
     * @return bool Whether the status was changed
     */
    public function finishWhenAllTasksFinished(): bool
    {
        if ($this->status === WorkStatus::Finished || ! $this->tasks()->exists()) {
            return false;
        }

        if ($this->tasks()->where('status', '!=', WorkStatus::Finished->value)->exists()) {
            return false;
        }

        $this->status = WorkStatus::Finished;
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
