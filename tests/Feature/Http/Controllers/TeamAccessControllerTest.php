<?php

use App\Models\Department;
use App\Models\Position;
use App\Models\User;
use App\Notifications\UserInvitationNotification;
use Illuminate\Contracts\Notifications\Dispatcher;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    $this->actingAs(User::factory()->leader()->create());
});

describe('store', function () {
    it('adds a team member without a password and emails an invitation', function () {
        Notification::fake();

        $response = $this->postJson(route('admin.api.team.store'), [
            'name' => 'New Engineer',
            'job_title' => 'QA Engineer',
            'department' => 'Quality',
            'position' => 'developer',
            'email' => 'qa@eocambo.dev',
        ])
            ->assertCreated()
            ->assertJsonPath('data.active', true)
            ->assertJsonPath('data.pendingInvite', true)
            ->assertJsonPath('meta.inviteSent', true)
            ->assertJsonPath('data.initials', 'NE')
            ->assertJsonMissingPath('data.password');

        $member = User::firstWhere('email', 'qa@eocambo.dev');

        expect($member->password)->toBeNull()
            ->and($member->can_login)->toBeTrue();

        Notification::assertSentTo($member, UserInvitationNotification::class);
    });

    it('still creates the member when the invitation email fails to send', function () {
        $this->mock(Dispatcher::class)->shouldReceive('send')->andThrow(new RuntimeException('smtp down'));

        $this->postJson(route('admin.api.team.store'), [
            'name' => 'New Engineer',
            'job_title' => 'QA Engineer',
            'position' => 'developer',
            'email' => 'qa@eocambo.dev',
        ])
            ->assertCreated()
            ->assertJsonPath('meta.inviteSent', false);

        $this->assertDatabaseHas('users', ['email' => 'qa@eocambo.dev']);
    });

    it('returns 422 for an email that is already registered', function () {
        User::factory()->create(['email' => 'qa@eocambo.dev']);

        $this->postJson(route('admin.api.team.store'), [
            'name' => 'Dup',
            'job_title' => 'QA',
            'position' => 'developer',
            'email' => 'qa@eocambo.dev',
        ])->assertUnprocessable()->assertJsonValidationErrors('email');
    });
});

describe('resend invitation', function () {
    it('resends the invitation to a pending member', function () {
        Notification::fake();
        $member = User::factory()->create(['password' => null]);

        $this->postJson(route('admin.api.team.invitation', $member))->assertOk();

        Notification::assertSentTo($member, UserInvitationNotification::class);
    });

    it('refuses to resend to a member who already has a password', function () {
        Notification::fake();
        $member = User::factory()->create();

        $this->postJson(route('admin.api.team.invitation', $member))->assertUnprocessable();

        Notification::assertNothingSent();
    });

    it('rate limits resending to one a minute per member', function () {
        Notification::fake();
        $member = User::factory()->create(['password' => null]);

        $this->postJson(route('admin.api.team.invitation', $member))->assertOk();
        $this->postJson(route('admin.api.team.invitation', $member))->assertTooManyRequests();
    });
});

describe('directory links', function () {
    it('links a new member to the selected department and position', function () {
        $department = Department::factory()->create(['name' => 'Quality']);
        $position = Position::factory()->create(['name' => 'QA Lead', 'is_leader' => true]);

        $this->postJson(route('admin.api.team.store'), [
            'name' => 'New Lead',
            'job_title' => 'QA Lead',
            'department_id' => $department->id,
            'position_id' => $position->id,
            'email' => 'new-lead@eocambo.dev',
            'password' => 'NewPassword123!',
            'password_confirmation' => 'NewPassword123!',
        ])
            ->assertCreated()
            ->assertJsonPath('data.departmentId', $department->id)
            ->assertJsonPath('data.departmentName', 'Quality')
            ->assertJsonPath('data.positionId', $position->id)
            ->assertJsonPath('data.positionName', 'QA Lead')
            ->assertJsonPath('data.position', 'leader');

        $this->assertDatabaseHas('users', [
            'email' => 'new-lead@eocambo.dev',
            'department_id' => $department->id,
            'department' => 'Quality',
            'position_id' => $position->id,
            'position' => 'leader',
        ]);
    });

    it('returns 422 for an unknown directory id', function () {
        $this->postJson(route('admin.api.team.store'), [
            'name' => 'Bad Link',
            'job_title' => 'Developer',
            'department_id' => 999999,
            'position_id' => 999999,
            'email' => 'bad-link@eocambo.dev',
            'password' => 'NewPassword123!',
            'password_confirmation' => 'NewPassword123!',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['department_id', 'position_id']);
    });

    it('updates a member directory links from the selected ids', function () {
        $department = Department::factory()->create(['name' => 'Platform']);
        $position = Position::factory()->create(['name' => 'Engineer', 'is_leader' => false]);
        $member = User::factory()->create();

        $this->patchJson(route('admin.api.team.update', $member), [
            'department_id' => $department->id,
            'position_id' => $position->id,
        ])
            ->assertOk()
            ->assertJsonPath('data.departmentName', 'Platform')
            ->assertJsonPath('data.positionName', 'Engineer');

        expect($member->fresh())
            ->department_id->toBe($department->id)
            ->position_id->toBe($position->id);
    });

    it('can unlink a member from a department', function () {
        $department = Department::factory()->create(['name' => 'Quality']);
        $member = User::factory()->create([
            'department' => 'Quality',
            'department_id' => $department->id,
        ]);

        $this->patchJson(route('admin.api.team.update', $member), ['department_id' => null])
            ->assertOk()
            ->assertJsonPath('data.departmentId', null)
            ->assertJsonPath('data.department', null);

        expect($member->fresh()->department)->toBeNull();
    });
});

describe('delete', function () {
    it('removes a member from the team directory', function () {
        $department = Department::factory()->create(['name' => 'Quality']);
        $position = Position::factory()->create(['name' => 'Reviewer']);
        $member = User::factory()->create([
            'department' => 'Quality',
            'department_id' => $department->id,
            'position_id' => $position->id,
        ]);

        $this->deleteJson(route('admin.api.team.destroy', $member))
            ->assertOk()
            ->assertJsonPath('data.departmentId', $department->id)
            ->assertJsonPath('data.positionId', $position->id);

        $this->assertModelMissing($member);
    });

    it('refuses to remove the signed-in account', function () {
        $member = User::factory()->leader()->create();

        $this->actingAs($member)
            ->deleteJson(route('admin.api.team.destroy', $member))
            ->assertStatus(409)
            ->assertJsonPath('message', 'You cannot remove the account you are signed in as.');

        $this->assertModelExists($member);
    });
});

describe('sign-in details', function () {
    it('sets a hashed password without returning it', function () {
        $member = User::factory()->create(['email' => 'dev@eocambo.dev']);
        $password = 'NewPassword123!';

        $response = $this->patchJson(route('admin.api.team.password', $member), [
            'password' => $password,
            'password_confirmation' => $password,
        ])
            ->assertOk()
            ->assertJsonPath('data.username', 'dev@eocambo.dev')
            ->assertJsonPath('data.active', true)
            ->assertJsonMissingPath('password');

        expect($response->getContent())->not->toContain($password);
        expect(Hash::check($password, $member->fresh()->password))->toBeTrue();
    });

    it('returns 422 when the password confirmation does not match', function () {
        $member = User::factory()->create();

        $this->patchJson(route('admin.api.team.password', $member), [
            'password' => 'NewPassword123!',
            'password_confirmation' => 'Different123!',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('password');
    });

    it('creates a login account for a member without one', function () {
        $member = User::factory()->create(['email' => null, 'can_login' => false]);

        $this->patchJson(route('admin.api.team.password', $member), [
            'email' => 'assignee@eocambo.dev',
            'password' => 'NewPassword123!',
            'password_confirmation' => 'NewPassword123!',
        ])
            ->assertOk()
            ->assertJsonPath('data.username', 'assignee@eocambo.dev');

        expect($member->fresh())
            ->email->toBe('assignee@eocambo.dev')
            ->can_login->toBeTrue();
    });

    it('requires an email when setting up a login for a member without one', function () {
        $member = User::factory()->create(['email' => null]);

        $this->patchJson(route('admin.api.team.password', $member), [
            'password' => 'NewPassword123!',
            'password_confirmation' => 'NewPassword123!',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');
    });
});
