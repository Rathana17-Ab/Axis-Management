<?php

namespace App\Http\Controllers;

use App\Enums\IssueSeverity;
use App\Enums\IssueStatus;
use App\Enums\TaskPriority;
use App\Enums\WorkspacePermission;
use App\Enums\WorkStatus;
use App\Http\Requests\ImportProjectTasksRequest;
use App\Http\Requests\StoreProjectTaskRequest;
use App\Http\Requests\UpdateProjectTaskRequest;
use App\Http\Resources\ProjectTaskResource;
use App\Models\Module;
use App\Models\ProjectTask;
use App\Notifications\TaskAssigned;
use App\Services\ProjectTaskCsvImporter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ProjectTaskController extends Controller
{
    /**
     * Relations returned with a task.
     *
     * @var list<string>
     */
    private const RELATIONS = ['issueNotes', 'employee', 'assignedBy', 'mainTask'];

    /**
     * Create a feature task (with an optional initial developer issue note).
     */
    public function store(StoreProjectTaskRequest $request, Module $module): JsonResponse
    {
        $this->authorizeWorkspacePermission(WorkspacePermission::RecordsManageAll);

        $validated = $request->validated();

        $task = DB::transaction(function () use ($validated, $module): ProjectTask {
            $progress = (float) ($validated['progress'] ?? 0);

            $task = $module->tasks()->make([
                'name' => $validated['name'],
                'main_task_id' => $validated['main_task_id'] ?? null,
                'description' => $validated['description'] ?? null,
                'priority' => $validated['priority'] ?? TaskPriority::High,
                'start_date' => $validated['start_date'] ?? null,
                'deadline' => $validated['deadline'] ?? null,
                'emp_id' => $validated['emp_id'],
                'assigned_by_id' => $validated['assigned_by_id'] ?? null,
                'est_hours' => $validated['est_hours'] ?? 8,
                'sort_order' => (int) $module->tasks()->max('sort_order') + 1,
            ]);
            // Status follows the progress, unless one was chosen explicitly (then progress follows the status)
            $task->applyProgress($progress);
            if (isset($validated['status'])) {
                $task->applyStatus(WorkStatus::from($validated['status']));
            }
            $task->save();

            $initialIssue = $validated['initial_issue'] ?? null;

            if (filled($initialIssue['encountered'] ?? null)) {
                $resolution = $initialIssue['resolution'] ?? null;

                $task->issueNotes()->create([
                    'category' => 'Bug / Blocker',
                    'severity' => IssueSeverity::High,
                    'status' => filled($resolution) ? IssueStatus::Resolved : IssueStatus::Open,
                    'encountered' => $initialIssue['encountered'],
                    'resolution' => filled($resolution) ? $resolution : null,
                    'author_name' => $task->employee?->name ?? 'Unknown',
                ]);
            }

            return $task;
        });

        $this->notifyAssignee($task);

        return ProjectTaskResource::make($task->load(self::RELATIONS))
            ->response()
            ->setStatusCode(201);
    }

    /**
     * Normalize a task list for preview without creating tasks.
     */
    public function previewImport(ImportProjectTasksRequest $request, Module $module, ProjectTaskCsvImporter $importer): JsonResponse
    {
        $this->authorizeWorkspacePermission(WorkspacePermission::RecordsManageAll);

        $file = $request->file('file');

        if (! $file instanceof UploadedFile) {
            throw ValidationException::withMessages(['file' => 'Choose a task list file to preview.']);
        }

        return response()->json(['data' => $importer->preview($file)]);
    }

    /**
     * Import a validated task list into a module.
     */
    public function import(ImportProjectTasksRequest $request, Module $module, ProjectTaskCsvImporter $importer): JsonResponse
    {
        $this->authorizeWorkspacePermission(WorkspacePermission::RecordsManageAll);

        $validated = $request->validated();
        $file = $request->file('file');

        if ($file instanceof UploadedFile) {
            $tasks = $importer->import($module, $file, $validated['main_task_id'] ?? null);
        } else {
            $rows = $validated['rows'] ?? null;

            if (! is_array($rows)) {
                throw ValidationException::withMessages(['rows' => 'Add at least one task row to import.']);
            }

            $tasks = $importer->importRows($module, $rows, $validated['main_task_id'] ?? null);
        }

        $tasks->each(fn (ProjectTask $task) => $this->notifyAssignee($task));

        return response()->json([
            'imported' => $tasks->count(),
            'warnings' => $importer->warnings(),
            'data' => ProjectTaskResource::collection($tasks)->resolve($request),
        ], 201);
    }

    /**
     * Inline edit of a task field (status, progress %, est hours, handler, dates, …).
     */
    public function update(UpdateProjectTaskRequest $request, ProjectTask $task): ProjectTaskResource
    {
        $this->authorizeWorkspaceRecord('update-record', $task);

        $validated = $request->validated();

        $task->fill(collect($validated)->except(['status', 'progress', 'act_seconds'])->all());

        if (array_key_exists('act_seconds', $validated)) {
            $task->setLoggedSeconds((int) $validated['act_seconds']);
        }

        if (array_key_exists('progress', $validated)) {
            $task->applyProgress((float) $validated['progress']);
        }

        if (array_key_exists('status', $validated)) {
            $task->applyStatus(WorkStatus::from($validated['status']));
        }

        $assigneeChanged = $task->isDirty('emp_id');
        $task->save();

        if ($assigneeChanged) {
            $this->notifyAssignee($task);
        }

        // Finishing the last open task finishes its main task too, without waiting for anyone to change it.
        $task->mainTask?->finishWhenAllTasksFinished();

        return ProjectTaskResource::make($task->load(self::RELATIONS));
    }

    /**
     * Tell the assignee about a task, unless they assigned it to themselves.
     */
    private function notifyAssignee(ProjectTask $task): void
    {
        $assignee = $task->employee;
        $actor = $this->actingMember();

        if ($assignee === null || $assignee->is($actor)) {
            return;
        }

        $assignee->notify(new TaskAssigned($task->loadMissing('module'), $actor?->name));
    }

    /**
     * Start or pause the server-accurate live stopwatch. Leaders only.
     */
    public function toggleTimer(ProjectTask $task): ProjectTaskResource
    {
        $this->authorizeWorkspaceRecord('update-record', $task);

        $task = DB::transaction(function () use ($task): ProjectTask {
            $locked = ProjectTask::query()->lockForUpdate()->findOrFail($task->id);

            $locked->is_running ? $locked->pauseTimer() : $locked->startTimer();
            $locked->save();

            return $locked;
        });

        return ProjectTaskResource::make($task->load(self::RELATIONS));
    }

    /**
     * Stop the stopwatch and clear the logged time.
     */
    public function resetTimer(ProjectTask $task): ProjectTaskResource
    {
        $this->authorizeWorkspaceRecord('update-record', $task);

        $task->resetTimer();
        $task->save();

        return ProjectTaskResource::make($task->load(self::RELATIONS));
    }

    /**
     * Delete a task and its issue notes.
     */
    public function destroy(ProjectTask $task): Response
    {
        $this->authorizeWorkspaceRecord('update-record', $task);

        $mainTask = $task->mainTask;
        $task->delete();
        $mainTask?->finishWhenAllTasksFinished();

        return response()->noContent();
    }
}
