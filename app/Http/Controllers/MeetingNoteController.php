<?php

namespace App\Http\Controllers;

use App\Enums\EmployeeStatus;
use App\Http\Requests\SaveMeetingNoteRequest;
use App\Http\Resources\MeetingNoteResource;
use App\Models\MeetingNote;
use App\Models\User;
use App\Notifications\MeetingNoteAdded;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class MeetingNoteController extends Controller
{
    /**
     * Relations returned with a note.
     *
     * @var list<string>
     */
    private const RELATIONS = ['createdBy', 'readers'];

    /**
     * Every meeting note, newest meeting first. All members can read them.
     */
    public function index(): AnonymousResourceCollection
    {
        return MeetingNoteResource::collection(
            MeetingNote::query()->with(self::RELATIONS)->orderByDesc('meeting_date')->orderByDesc('id')->get()
        );
    }

    /**
     * Write a note and tell every other active member, so everyone sees it. Leaders and planners only.
     */
    public function store(SaveMeetingNoteRequest $request): JsonResponse
    {
        $this->authorizeTaskAssigning('Only leaders, or members allowed to assign tasks, can write meeting notes.');

        $note = MeetingNote::query()->create([
            ...$request->validated(),
            'created_by_id' => $this->actingMember()?->id,
        ]);

        User::query()->where('status', EmployeeStatus::Active)->whereKeyNot($note->created_by_id ?? 0)->get()
            ->each(fn (User $member) => $member->notify(new MeetingNoteAdded($note)));

        return MeetingNoteResource::make($note->load(self::RELATIONS))->response()->setStatusCode(201);
    }

    /**
     * Change a note. Leaders and planners only. Editing keeps who has already read it.
     */
    public function update(SaveMeetingNoteRequest $request, MeetingNote $meetingNote): MeetingNoteResource
    {
        $this->authorizeTaskAssigning('Only leaders, or members allowed to assign tasks, can edit meeting notes.');

        $meetingNote->update($request->validated());

        return MeetingNoteResource::make($meetingNote->load(self::RELATIONS));
    }

    /**
     * Delete a note. Leaders and planners only.
     */
    public function destroy(MeetingNote $meetingNote): JsonResponse
    {
        $this->authorizeTaskAssigning('Only leaders, or members allowed to assign tasks, can delete meeting notes.');

        $meetingNote->delete();

        return response()->json(['deleted' => true]);
    }

    /**
     * The signed-in member confirms they have read the note.
     */
    public function read(MeetingNote $meetingNote): MeetingNoteResource
    {
        $member = $this->actingMember() ?? abort(403);

        $meetingNote->readers()->syncWithoutDetaching([$member->id => ['read_at' => now()]]);

        return MeetingNoteResource::make($meetingNote->load(self::RELATIONS));
    }
}
