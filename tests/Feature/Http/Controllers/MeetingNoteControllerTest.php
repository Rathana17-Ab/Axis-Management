<?php

use App\Enums\EmployeeStatus;
use App\Models\MeetingNote;
use App\Models\User;
use App\Notifications\MeetingNoteAdded;
use Illuminate\Support\Facades\Notification;

describe('index', function () {
    it('lists the notes newest meeting first for any member', function () {
        MeetingNote::factory()->create(['title' => 'Older', 'meeting_date' => '2026-12-01']);
        MeetingNote::factory()->create(['title' => 'Newer', 'meeting_date' => '2026-12-10']);

        $this->actingAs(User::factory()->create())
            ->getJson(route('admin.api.meeting-notes.list'))
            ->assertOk()
            ->assertJsonPath('data.0.title', 'Newer')
            ->assertJsonPath('data.1.title', 'Older')
            ->assertJsonPath('data.0.readers', null);
    });
});

describe('writing', function () {
    it('lets a leader write, edit and delete a note', function () {
        $leader = User::factory()->leader()->create();
        $this->actingAs($leader);

        $id = $this->postJson(route('admin.api.meeting-notes.store'), [
            'title' => 'Meeting note',
            'meeting_date' => '2026-12-12',
            'body' => "1- Update V2:\n• Axis Hotel PMS",
        ])->assertCreated()
            ->assertJsonPath('data.createdBy', $leader->name)
            ->assertJsonPath('data.body', "1- Update V2:\n• Axis Hotel PMS")
            ->json('data.id');

        $this->patchJson(route('admin.api.meeting-notes.update', $id), [
            'title' => 'Meeting note v2',
            'meeting_date' => '2026-12-12',
            'body' => 'Changed',
        ])->assertOk()->assertJsonPath('data.title', 'Meeting note v2');

        $this->deleteJson(route('admin.api.meeting-notes.destroy', $id))->assertOk();
        expect(MeetingNote::count())->toBe(0);
    });

    it('does not let a plain member write, edit or delete a note', function () {
        $note = MeetingNote::factory()->create();
        $this->actingAs(User::factory()->create());

        $this->postJson(route('admin.api.meeting-notes.store'), ['title' => 'x', 'meeting_date' => '2026-12-12', 'body' => 'x'])->assertForbidden();
        $this->patchJson(route('admin.api.meeting-notes.update', $note), ['title' => 'x', 'meeting_date' => '2026-12-12', 'body' => 'x'])->assertForbidden();
        $this->deleteJson(route('admin.api.meeting-notes.destroy', $note))->assertForbidden();
    });

    it('requires a title, a date and the text', function () {
        $this->actingAs(User::factory()->leader()->create())
            ->postJson(route('admin.api.meeting-notes.store'), [])
            ->assertJsonValidationErrors(['title', 'meeting_date', 'body']);
    });
});

describe('read confirmation', function () {
    it('records who has read a note and shows the list only to planners', function () {
        $note = MeetingNote::factory()->create();
        $member = User::factory()->create(['name' => 'Dara']);

        $this->actingAs($member)
            ->postJson(route('admin.api.meeting-notes.read', $note))
            ->assertOk()
            ->assertJsonPath('data.read', true)
            ->assertJsonPath('data.readers', null);

        // Confirming twice keeps a single record.
        $this->postJson(route('admin.api.meeting-notes.read', $note))->assertOk();
        expect($note->readers()->count())->toBe(1);

        $this->actingAs(User::factory()->leader()->create())
            ->getJson(route('admin.api.meeting-notes.list'))
            ->assertJsonPath('data.0.read', false)
            ->assertJsonPath('data.0.readers.0.name', 'Dara');
    });
});

describe('notification', function () {
    it('tells every other active member when a note is published', function () {
        Notification::fake();
        $leader = User::factory()->leader()->create();
        $member = User::factory()->create();
        $inactive = User::factory()->create(['status' => EmployeeStatus::Inactive]);

        $this->actingAs($leader)->postJson(route('admin.api.meeting-notes.store'), [
            'title' => 'Meeting note',
            'meeting_date' => '2026-12-12',
            'body' => 'Update V2',
        ])->assertCreated();

        Notification::assertSentTo($member, MeetingNoteAdded::class);
        Notification::assertNotSentTo([$leader, $inactive], MeetingNoteAdded::class);
    });

    it('does not notify anyone when a note is edited', function () {
        Notification::fake();
        $note = MeetingNote::factory()->create();

        $this->actingAs(User::factory()->leader()->create())
            ->patchJson(route('admin.api.meeting-notes.update', $note), ['title' => 'x', 'meeting_date' => '2026-12-12', 'body' => 'x'])
            ->assertOk();

        Notification::assertNothingSent();
    });
});
