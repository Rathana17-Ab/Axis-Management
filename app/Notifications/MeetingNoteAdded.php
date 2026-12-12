<?php

namespace App\Notifications;

use App\Models\MeetingNote;

class MeetingNoteAdded extends AxisNotification
{
    public function __construct(public MeetingNote $note) {}

    /**
     * @return array{kind: string, title: string, body: string, page: string, module_id?: int|null, task_id?: int|null}
     */
    public function summary(): array
    {
        return [
            'kind' => 'meeting_note_added',
            'title' => 'New meeting note',
            'body' => ($this->note->createdBy?->name ?? 'A leader').' wrote "'.$this->note->title.'". Please read it.',
            'page' => 'meeting-notes',
        ];
    }
}
