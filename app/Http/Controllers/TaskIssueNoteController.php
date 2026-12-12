<?php

namespace App\Http\Controllers;

use App\Enums\IssueStatus;
use App\Http\Requests\StoreTaskIssueNoteRequest;
use App\Http\Requests\UpdateTaskIssueNoteRequest;
use App\Http\Resources\TaskIssueNoteResource;
use App\Models\ProjectTask;
use App\Models\TaskIssueNote;
use App\Models\User;
use App\Notifications\IssueAdded;
use App\Notifications\IssueFixed;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

class TaskIssueNoteController extends Controller
{
    /**
     * Log a developer encounter & fix note against a task.
     */
    public function store(StoreTaskIssueNoteRequest $request, ProjectTask $task): JsonResponse
    {
        $this->authorizeWorkspaceRecord('view-record', $task);

        $validated = $request->validated();

        $note = $task->issueNotes()->create([
            ...$validated,
            // Blank means "not fixed yet": store nothing rather than placeholder text
            'resolution' => filled($validated['resolution'] ?? null) ? $validated['resolution'] : null,
            'author_name' => $this->actingMember()?->name ?? 'Unknown',
            'author_id' => $this->actingMember()?->id,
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
        // Everyone who can see the task can check and fix its issues together.
        $this->authorizeWorkspaceRecord('view-record', $issue->task);

        $resolution = $request->validated('resolution');
        $newResolution = filled($resolution) ? $resolution : null;
        $changed = $newResolution !== null && $newResolution !== $issue->resolution;
        $issue->update(['resolution' => $newResolution]);

        if ($changed) {
            $this->notifyAuthor($issue);
        }

        return TaskIssueNoteResource::make($issue);
    }

    /**
     * Cycle the issue status: Open → Investigating → Resolved → Open.
     */
    public function cycleStatus(TaskIssueNote $issue): TaskIssueNoteResource
    {
        $this->authorizeWorkspaceRecord('view-record', $issue->task);

        $issue->update(['status' => $issue->status->next()]);

        if ($issue->status === IssueStatus::Resolved) {
            $this->notifyAuthor($issue);
        }

        return TaskIssueNoteResource::make($issue);
    }

    /**
     * Tell the person who logged the issue that someone else has fixed it.
     */
    private function notifyAuthor(TaskIssueNote $issue): void
    {
        $actor = $this->actingMember();
        $author = $issue->authorUser();

        if ($author !== null && ! $author->is($actor)) {
            $author->notify(new IssueFixed($issue, $actor?->name));
        }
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
