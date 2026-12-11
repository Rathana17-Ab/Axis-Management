<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreTaskIssueNoteRequest;
use App\Http\Requests\UpdateTaskIssueNoteRequest;
use App\Http\Resources\TaskIssueNoteResource;
use App\Models\ProjectTask;
use App\Models\TaskIssueNote;
use App\Models\User;
use App\Notifications\IssueAdded;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

class TaskIssueNoteController extends Controller
{
    /**
     * Log a developer encounter & fix note against a task.
     */
    public function store(StoreTaskIssueNoteRequest $request, ProjectTask $task): JsonResponse
    {
        $this->authorizeWorkspaceRecord('update-record', $task);

        $validated = $request->validated();

        $note = $task->issueNotes()->create([
            ...$validated,
            // Blank means "not fixed yet": store nothing rather than placeholder text
            'resolution' => filled($validated['resolution'] ?? null) ? $validated['resolution'] : null,
            'author_name' => $this->actingMember()?->name ?? 'Unknown',
        ]);

        $actor = $this->actingMember();
        $task->loadMissing(['employee', 'assignedBy']);

        collect([$task->employee, $task->assignedBy])
            ->filter()
            ->unique('id')
            ->reject(fn (User $person): bool => $person->is($actor))
            ->each(fn (User $person) => $person->notify(new IssueAdded($note)));

        return TaskIssueNoteResource::make($note)->response()->setStatusCode(201);
    }

    /**
     * Update the resolution text of an issue note.
     */
    public function update(UpdateTaskIssueNoteRequest $request, TaskIssueNote $issue): TaskIssueNoteResource
    {
        $this->authorizeWorkspaceRecord('update-record', $issue->task);

        $resolution = $request->validated('resolution');
        $issue->update(['resolution' => filled($resolution) ? $resolution : null]);

        return TaskIssueNoteResource::make($issue);
    }

    /**
     * Cycle the issue status: Open → Investigating → Resolved → Open.
     */
    public function cycleStatus(TaskIssueNote $issue): TaskIssueNoteResource
    {
        $this->authorizeWorkspaceRecord('update-record', $issue->task);

        $issue->update(['status' => $issue->status->next()]);

        return TaskIssueNoteResource::make($issue);
    }

    /**
     * Delete an issue note.
     */
    public function destroy(TaskIssueNote $issue): Response
    {
        $this->authorizeWorkspaceRecord('update-record', $issue->task);

        $issue->delete();

        return response()->noContent();
    }
}
