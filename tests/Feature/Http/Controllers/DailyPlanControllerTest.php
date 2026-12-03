<?php

use App\Enums\RecordShareAbility;
use App\Enums\TelegramDeliveryStatus;
use App\Enums\WorkspaceRole;
use App\Jobs\SendDailyPlanToTelegram;
use App\Models\DailyPlan;
use App\Models\DailyPlanItem;
use App\Models\ProjectTask;
use App\Models\RecordShare;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\SalesAccessSeeder;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    Queue::fake();
    config([
        'services.telegram.bot_token' => 'test-bot-token',
        'services.telegram.daily_plan_chat_id' => '-1001234567890',
    ]);
});

describe('show', function () {
    it('returns no plan for a date that has not been planned', function () {
        $this->actingAs(User::factory()->create())
            ->getJson(route('admin.api.daily-plans.show', '2026-12-02'))
            ->assertOk()
            ->assertExactJson(['data' => null]);
    });

    it('returns the saved assignments and Telegram status for the date', function () {
        $assignee = User::factory()->create(['name' => 'Dara']);
        $plan = DailyPlan::factory()->sent()->create(['plan_date' => '2026-12-02']);
        $item = DailyPlanItem::factory()->for($plan)->create(['user_id' => $assignee->id]);

        $this->actingAs(User::factory()->create())
            ->getJson(route('admin.api.daily-plans.show', '2026-12-02'))
            ->assertOk()
            ->assertJsonPath('data.date', '2026-12-02')
            ->assertJsonPath('data.telegram.status', 'sent')
            ->assertJsonPath('data.items.0.taskId', $item->project_task_id)
            ->assertJsonPath('data.items.0.assignee', 'Dara');
    });

    it('shows a member limited to shared records only their own and shared tasks', function () {
        $this->seed(SalesAccessSeeder::class);
        $member = User::factory()->create();
        $member->roles()->attach(Role::query()->where('slug', WorkspaceRole::SalesPerson->value)->firstOrFail());

        $plan = DailyPlan::factory()->create(['plan_date' => '2026-12-02']);
        $own = DailyPlanItem::factory()->for($plan)->create(['user_id' => $member->id]);
        $shared = DailyPlanItem::factory()->for($plan)->create();
        DailyPlanItem::factory()->for($plan)->create();
        RecordShare::factory()->create([
            'shareable_type' => (new ProjectTask)->getMorphClass(),
            'shareable_id' => $shared->project_task_id,
            'user_id' => $member->id,
            'ability' => RecordShareAbility::View->value,
        ]);

        $response = $this->actingAs($member)
            ->getJson(route('admin.api.daily-plans.show', '2026-12-02'))
            ->assertOk();

        expect(collect($response->json('data.items'))->pluck('taskId')->sort()->values()->all())
            ->toBe(collect([$own->project_task_id, $shared->project_task_id])->sort()->values()->all());
    });

    it('returns 404 for a date that does not exist', function () {
        $this->actingAs(User::factory()->create())
            ->getJson(route('admin.api.daily-plans.show', '2026-02-30'))
            ->assertNotFound();
    });
});

describe('update', function () {
    it('saves the assignments in order and queues the Telegram post', function () {
        $leader = User::factory()->leader()->create(['name' => 'Sopheak']);
        $first = ProjectTask::factory()->create();
        $second = ProjectTask::factory()->create();
        $assignee = User::factory()->create();

        $this->actingAs($leader)
            ->putJson(route('admin.api.daily-plans.update', '2026-12-02'), [
                'items' => [
                    ['task_id' => $second->id, 'user_id' => $assignee->id],
                    ['task_id' => $first->id, 'user_id' => null],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('data.createdBy', 'Sopheak')
            ->assertJsonPath('data.telegram.status', 'sending')
            ->assertJsonPath('data.items.0.taskId', $second->id)
            ->assertJsonPath('data.items.0.userId', $assignee->id)
            ->assertJsonPath('data.items.1.taskId', $first->id);

        $plan = DailyPlan::query()->sole();
        Queue::assertPushed(SendDailyPlanToTelegram::class, fn (SendDailyPlanToTelegram $job): bool => $job->dailyPlan->is($plan));
    });

    it('saves a plan that lives only in the Daily Plan, with no task behind it', function () {
        $leader = User::factory()->leader()->create();
        $assignee = User::factory()->create(['name' => 'Dara']);
        $task = ProjectTask::factory()->create();

        $this->actingAs($leader)
            ->putJson(route('admin.api.daily-plans.update', '2026-12-02'), [
                'save_only' => true,
                'items' => [
                    ['task_id' => $task->id, 'user_id' => null],
                    [
                        'title' => 'Fix the invoice export',
                        'description' => "*Fix the invoice export\n- Add a test",
                        'user_id' => $assignee->id,
                        'assigned_by_id' => $leader->id,
                        'start_date' => '2026-12-02',
                        'deadline' => '2026-12-03',
                        'est_hours' => 6.5,
                        'issue_encountered' => 'Export times out',
                        'issue_resolution' => 'Stream the rows',
                    ],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('data.items.0.plan', null)
            ->assertJsonPath('data.items.1.taskId', null)
            ->assertJsonPath('data.items.1.assignee', 'Dara')
            ->assertJsonPath('data.items.1.plan.title', 'Fix the invoice export')
            ->assertJsonPath('data.items.1.plan.estHours', 6.5)
            ->assertJsonPath('data.items.1.plan.issueResolution', 'Stream the rows');

        expect(ProjectTask::query()->count())->toBe(1);
    });

    it('rejects a plan item that has neither a task nor a title', function () {
        $this->actingAs(User::factory()->leader()->create())
            ->putJson(route('admin.api.daily-plans.update', '2026-12-02'), ['items' => [['user_id' => null]]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('items.0.title');
    });

    it('needs the issue before its fix on a plan-only item', function () {
        $this->actingAs(User::factory()->leader()->create())
            ->putJson(route('admin.api.daily-plans.update', '2026-12-02'), ['items' => [['title' => 'Plan', 'issue_resolution' => 'Restart it']]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('items.0.issue_encountered');
    });

    it('lists plan-only items in the Telegram message', function () {
        $plan = DailyPlan::factory()->create(['plan_date' => '2026-12-02']);
        DailyPlanItem::factory()->for($plan)->create(['project_task_id' => null, 'title' => 'Fix the invoice export', 'deadline' => '2026-12-03']);

        expect($plan->fresh()->toTelegramMessage())
            ->toContain('Other plans')
            ->toContain('Fix the invoice export')
            ->toContain('due 3 Dec');
    });

    it('replaces the earlier assignments when the plan is saved again', function () {
        $plan = DailyPlan::factory()->sent()->create(['plan_date' => '2026-12-02']);
        DailyPlanItem::factory()->for($plan)->count(2)->create();
        $task = ProjectTask::factory()->create();

        $this->actingAs(User::factory()->leader()->create())
            ->putJson(route('admin.api.daily-plans.update', '2026-12-02'), ['items' => [['task_id' => $task->id]]])
            ->assertOk()
            ->assertJsonCount(1, 'data.items');

        expect(DailyPlan::query()->count())->toBe(1)
            ->and($plan->items()->pluck('project_task_id')->all())->toBe([$task->id])
            ->and($plan->fresh()->telegram_message_id)->toBe(501);
    });

    it('saves a removal without posting to Telegram, even when it empties the plan', function () {
        $plan = DailyPlan::factory()->sent()->create(['plan_date' => '2026-12-02']);
        DailyPlanItem::factory()->for($plan)->count(2)->create();

        $this->actingAs(User::factory()->leader()->create())
            ->putJson(route('admin.api.daily-plans.update', '2026-12-02'), ['save_only' => true, 'items' => []])
            ->assertOk()
            ->assertJsonCount(0, 'data.items');

        expect($plan->items()->count())->toBe(0);
        Queue::assertNothingPushed();
    });

    it('still requires a task when saving to send to Telegram', function () {
        $this->actingAs(User::factory()->leader()->create())
            ->putJson(route('admin.api.daily-plans.update', '2026-12-02'), ['items' => []])
            ->assertJsonValidationErrors('items');
    });

    it('saves the plan but reports that Telegram is not set up', function () {
        config(['services.telegram.bot_token' => null]);
        $task = ProjectTask::factory()->create();

        $this->actingAs(User::factory()->leader()->create())
            ->putJson(route('admin.api.daily-plans.update', '2026-12-02'), ['items' => [['task_id' => $task->id]]])
            ->assertOk()
            ->assertJsonPath('data.telegram.status', 'failed')
            ->assertJsonPath('data.telegram.error', 'Telegram is not set up. Add TELEGRAM_BOT_TOKEN and TELEGRAM_DAILY_PLAN_CHAT_ID to .env.');

        expect(DailyPlanItem::query()->count())->toBe(1);
        Queue::assertNothingPushed();
    });

    it('forbids members who are not leaders', function () {
        $task = ProjectTask::factory()->create();

        $this->actingAs(User::factory()->create())
            ->putJson(route('admin.api.daily-plans.update', '2026-12-02'), ['items' => [['task_id' => $task->id]]])
            ->assertForbidden();

        expect(DailyPlan::query()->count())->toBe(0);
        Queue::assertNothingPushed();
    });

    it('rejects an invalid list of assignments', function (Closure $items, string $errorKey) {
        $this->actingAs(User::factory()->leader()->create())
            ->putJson(route('admin.api.daily-plans.update', '2026-12-02'), ['items' => $items()])
            ->assertUnprocessable()
            ->assertJsonValidationErrors($errorKey);

        expect(DailyPlan::query()->count())->toBe(0);
    })->with([
        'no tasks' => [fn (): array => [], 'items'],
        'the same task twice' => [function (): array {
            $task = ProjectTask::factory()->create();

            return [['task_id' => $task->id], ['task_id' => $task->id]];
        }, 'items.0.task_id'],
        'an inactive assignee' => [fn (): array => [[
            'task_id' => ProjectTask::factory()->create()->id,
            'user_id' => User::factory()->inactive()->create()->id,
        ]], 'items.0.user_id'],
    ]);
});

describe('send', function () {
    it('queues the saved plan for Telegram again', function () {
        $plan = DailyPlan::factory()->create([
            'plan_date' => '2026-12-02',
            'telegram_status' => TelegramDeliveryStatus::Failed,
            'telegram_error' => 'Telegram: Too Many Requests',
        ]);

        $this->actingAs(User::factory()->leader()->create())
            ->postJson(route('admin.api.daily-plans.send', '2026-12-02'))
            ->assertOk()
            ->assertJsonPath('data.telegram.status', 'sending')
            ->assertJsonPath('data.telegram.error', null);

        Queue::assertPushed(SendDailyPlanToTelegram::class, fn (SendDailyPlanToTelegram $job): bool => $job->dailyPlan->is($plan));
    });

    it('returns 404 when no plan was saved for the date', function () {
        $this->actingAs(User::factory()->leader()->create())
            ->postJson(route('admin.api.daily-plans.send', '2026-12-02'))
            ->assertNotFound();
    });

    it('forbids members who are not leaders', function () {
        DailyPlan::factory()->create(['plan_date' => '2026-12-02']);

        $this->actingAs(User::factory()->create())
            ->postJson(route('admin.api.daily-plans.send', '2026-12-02'))
            ->assertForbidden();

        Queue::assertNothingPushed();
    });
});
