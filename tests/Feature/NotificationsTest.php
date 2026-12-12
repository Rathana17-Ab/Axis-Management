<?php

use App\Enums\IssueStatus;
use App\Models\CtoReport;
use App\Models\MainTask;
use App\Models\Module;
use App\Models\ProjectTask;
use App\Models\TaskIssueNote;
use App\Models\User;
use App\Notifications\Channels\TelegramChannel;
use App\Notifications\IssueAdded;
use App\Notifications\IssueFixed;
use App\Notifications\ReportFiled;
use App\Notifications\TaskAssigned;
use App\Notifications\TaskDeadlineReminder;
use App\Services\TelegramLinker;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    config(['services.telegram.bot_token' => 'test-token']);
    $this->leader = User::factory()->leader()->create();
    $this->actingAs($this->leader);
});

it('notifies the assignee when a task is created, but not when assigning to yourself', function () {
    Notification::fake();
    $module = Module::factory()->create();
    $mainTask = MainTask::factory()->create(['module_id' => $module->id]);
    $dev = User::factory()->create();

    $this->postJson(route('admin.api.tasks.store', $module), ['main_task_id' => $mainTask->id, 'name' => 'A', 'emp_id' => $dev->id])->assertCreated();
    $this->postJson(route('admin.api.tasks.store', $module), ['main_task_id' => $mainTask->id, 'name' => 'B', 'emp_id' => $this->leader->id])->assertCreated();

    Notification::assertSentTo($dev, TaskAssigned::class);
    Notification::assertNotSentTo($this->leader, TaskAssigned::class);
});

it('notifies the new assignee only when the assignee changes', function () {
    Notification::fake();
    $task = ProjectTask::factory()->create();
    $dev = User::factory()->create();

    $this->patchJson(route('admin.api.tasks.update', $task), ['name' => 'Renamed'])->assertOk();
    Notification::assertNothingSent();

    $this->patchJson(route('admin.api.tasks.update', $task), ['emp_id' => $dev->id])->assertOk();
    Notification::assertSentTo($dev, TaskAssigned::class);
});

it('tells the task assignee about an issue added by someone else', function () {
    Notification::fake();
    $dev = User::factory()->create();
    $task = ProjectTask::factory()->create(['emp_id' => $dev->id, 'assigned_by_id' => $this->leader->id]);

    $this->postJson(route('admin.api.issues.store', $task), [
        'category' => 'Bug / Blocker', 'severity' => 'High', 'status' => 'Open', 'encountered' => 'Crash on save',
    ])->assertCreated();

    Notification::assertSentTo($dev, IssueAdded::class);
    Notification::assertNotSentTo($this->leader, IssueAdded::class);
});

it('tells the other leaders when a report is filed', function () {
    Notification::fake();
    $otherLeader = User::factory()->leader()->create();
    $payload = CtoReport::factory()->make()->toArray();

    $this->postJson(route('admin.api.reports.store'), $payload);

    Notification::assertSentTo($otherLeader, ReportFiled::class);
    Notification::assertNotSentTo($this->leader, ReportFiled::class);
});

it('sends through the bell and email, and Telegram only when linked', function () {
    $task = ProjectTask::factory()->create();
    $linked = User::factory()->create(['telegram_chat_id' => '123']);
    $unlinked = User::factory()->create(['telegram_chat_id' => null]);
    $notification = new TaskDeadlineReminder($task, TaskDeadlineReminder::WHEN_TODAY);

    expect($notification->via($linked))->toContain('database', 'mail', TelegramChannel::class)
        ->and($notification->via($unlinked))->not->toContain(TelegramChannel::class);
});

it('posts to Telegram and unlinks a chat that blocked the bot', function () {
    Http::fake([
        'api.telegram.org/*/sendMessage' => Http::sequence()
            ->push(['ok' => true])
            ->push(['ok' => false, 'description' => 'Forbidden: bot was blocked by the user'], 403),
    ]);
    $user = User::factory()->create(['telegram_chat_id' => '123']);
    $notification = new TaskDeadlineReminder(ProjectTask::factory()->create(), TaskDeadlineReminder::WHEN_OVERDUE);
    $channel = app(TelegramChannel::class);

    $channel->send($user, $notification);
    expect($user->fresh()->telegram_chat_id)->toBe('123');

    $channel->send($user, $notification);
    expect($user->fresh()->telegram_chat_id)->toBeNull();
});

it('lists, reads and clears notifications for the signed-in person', function () {
    $task = ProjectTask::factory()->create();
    $this->leader->notifyNow(new TaskAssigned($task, 'Boss'), ['database']);
    $this->leader->notifyNow(new TaskAssigned($task, 'Boss'), ['database']);

    $this->getJson(route('admin.api.notifications.index'))
        ->assertOk()
        ->assertJsonPath('unread', 2)
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.kind', 'task_assigned');

    $first = $this->leader->notifications()->first();
    $this->postJson(route('admin.api.notifications.read', $first->id))->assertNoContent();
    expect($this->leader->unreadNotifications()->count())->toBe(1);

    $this->postJson(route('admin.api.notifications.read-all'))->assertNoContent();
    expect($this->leader->unreadNotifications()->count())->toBe(0);
});

it("will not mark someone else's notification as read", function () {
    $other = User::factory()->create();
    $other->notifyNow(new TaskAssigned(ProjectTask::factory()->create(), null), ['database']);

    $this->postJson(route('admin.api.notifications.read', $other->notifications()->first()->id))->assertNotFound();
});

it('reminds assignees of tasks due today, tomorrow and overdue, but not finished ones', function () {
    Notification::fake();
    $dev = User::factory()->create();
    ProjectTask::factory()->create(['emp_id' => $dev->id, 'deadline' => today()]);
    ProjectTask::factory()->create(['emp_id' => $dev->id, 'deadline' => today()->addDay()]);
    ProjectTask::factory()->create(['emp_id' => $dev->id, 'deadline' => today()->subDay()]);
    ProjectTask::factory()->create(['emp_id' => $dev->id, 'deadline' => today()->addDays(5)]);
    ProjectTask::factory()->create(['emp_id' => $dev->id, 'deadline' => today(), 'status' => 'Finished', 'progress' => 100]);

    $this->artisan('notifications:deadlines')->assertSuccessful();

    Notification::assertSentToTimes($dev, TaskDeadlineReminder::class, 3);
});

it('links a Telegram chat from a /start code and ignores expired ones', function () {
    $linker = app(TelegramLinker::class);
    $code = $linker->createCode($this->leader);
    Http::fake([
        'api.telegram.org/*/getUpdates*' => Http::response(['ok' => true, 'result' => [
            ['update_id' => 7, 'message' => ['chat' => ['id' => 555, 'type' => 'private'], 'text' => "/start {$code}"]],
            ['update_id' => 8, 'message' => ['chat' => ['id' => 556, 'type' => 'private'], 'text' => '/start ZZZZZZZZZZ']],
            ['update_id' => 9, 'message' => ['chat' => ['id' => -1, 'type' => 'group'], 'text' => "/start {$code}"]],
        ]]),
        'api.telegram.org/*/sendMessage' => Http::response(['ok' => true]),
    ]);

    expect($linker->syncPending())->toBe(1)
        ->and($this->leader->fresh()->telegram_chat_id)->toBe('555')
        ->and(Cache::get('telegram-link:offset'))->toBe(10);
});

it('creates a link code and unlinks through the API', function () {
    Http::fake(['api.telegram.org/*/getMe' => Http::response(['ok' => true, 'result' => ['username' => 'axis_bot']])]);
    Cache::forget('telegram-link:bot-username');

    $this->postJson(route('admin.api.telegram-link.code'))
        ->assertOk()
        ->assertJsonPath('url', fn ($url) => str_starts_with($url, 'https://t.me/axis_bot?start='));

    $this->leader->forceFill(['telegram_chat_id' => '1'])->save();
    $this->deleteJson(route('admin.api.telegram-link.unlink'))->assertNoContent();
    expect($this->leader->fresh()->telegram_chat_id)->toBeNull();
});

it('tells the person who logged an issue when someone else fixes it, but not when they fix it themselves', function () {
    Notification::fake();
    $author = User::factory()->create(['name' => 'Issue Author']);
    $task = ProjectTask::factory()->create();
    $note = TaskIssueNote::factory()->for($task, 'task')->create(['author_name' => 'Issue Author', 'author_id' => $author->id, 'resolution' => null]);

    $this->patchJson(route('admin.api.issues.update', $note), ['resolution' => 'Cleared the cache'])->assertOk();
    Notification::assertSentToTimes($author, IssueFixed::class, 1);

    $this->actingAs($author)->patchJson(route('admin.api.issues.update', $note), ['resolution' => 'My own change'])->assertOk();
    Notification::assertSentToTimes($author, IssueFixed::class, 1);
});

it('also tells the issue author when the status reaches Resolved', function () {
    Notification::fake();
    $author = User::factory()->create(['name' => 'Legacy Author']);
    $note = TaskIssueNote::factory()->create(['author_name' => 'Legacy Author', 'status' => IssueStatus::Investigating]);

    $this->postJson(route('admin.api.issues.cycle', $note))->assertOk();

    Notification::assertSentTo($author, IssueFixed::class);
});
