<?php

namespace App\Http\Resources;

use App\Models\MeetingNote;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin MeetingNote
 */
class MeetingNoteResource extends JsonResource
{
    /**
     * Transform the resource into the shape consumed by the Axis workspace JS.
     * Who has read a note is only returned to members who can plan (the ones who write notes).
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $viewer = User::currentWorkspaceUser();

        return [
            'id' => $this->id,
            'title' => $this->title,
            'meetingDate' => $this->meeting_date->toDateString(),
            'body' => $this->body,
            'createdBy' => $this->createdBy?->name,
            'createdById' => $this->created_by_id,
            'createdAt' => $this->created_at?->toIso8601String(),
            'updatedAt' => $this->updated_at?->toIso8601String(),
            'read' => $viewer !== null && $this->readers->contains('id', $viewer->id),
            'readers' => $viewer?->canAssignTasks()
                ? $this->readers->map(fn (User $reader): array => [
                    'id' => $reader->id,
                    'name' => $reader->name,
                    'readAt' => $reader->pivot->read_at,
                ])->values()
                : null,
        ];
    }
}
