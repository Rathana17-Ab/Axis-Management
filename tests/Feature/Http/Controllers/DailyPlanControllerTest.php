<?php

use App\Enums\RecordShareAbility;
use App\Enums\TelegramDeliveryStatus;
use App\Enums\WorkspaceRole;
use App\Http\Middleware\VerifyCsrfToken;
use App\Jobs\SendDailyPlanToTelegram;
use App\Models\DailyPlan;
use App\Models\DailyPlanItem;
use App\Models\Module;
use App\Models\Project;
use App\Models\ProjectTask;
use App\Models\RecordShare;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\SalesAccessSeeder;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    $this->withoutMiddleware([
        VerifyCsrfToken::class,
        ValidateCsrfToken::class,
    ]);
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

    it('posts a message edited in the preview as typed when saving and sending', function () {
        $leader = User::factory()->leader()->create();
        $task = ProjectTask::factory()->create();

        $this->actingAs($leader)
            ->putJson(route('admin.api.daily-plans.update', '2026-12-02'), [
                'scope' => 'report',
                'message' => 'Dear bong, edited in the preview',
                'items' => [['task_id' => $task->id]],
            ])
            ->assertOk();

        Queue::assertPushed(SendDailyPlanToTelegram::class, fn (SendDailyPlanToTelegram $job): bool => $job->customText === 'Dear bong, edited in the preview');
    });

    it('saves a plan that lives only in the Daily Plan, with no task behind it', function () {
        $leader = User::factory()->leader()->create();
        $assignee = User::factory()->create(['name' => 'Dara']);
        $task = ProjectTask::factory()->create();
        Project::factory()->create();
        $product = Module::factory()->create(['name' => 'Axis']);

        $this->actingAs($leader)
            ->putJson(route('admin.api.daily-plans.update', '2026-12-02'), [
                'save_only' => true,
                'items' => [
                    ['task_id' => $task->id, 'user_id' => null],
                    [
                        'product_id' => $product->id,
                        'title' => 'Fix the invoice export',
                        'description' => "*Fix the invoice export\n- Add a test",
                        'user_id' => $assignee->id,
                        'assigned_by_id' => $leader->id,
                        'start_date' => '2026-12-02',
                        'deadline' => '2026-12-03',
                        'est_hours' => 6.5,
                    ],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('data.items.0.plan', null)
            ->assertJsonPath('data.items.1.taskId', null)
            ->assertJsonPath('data.items.1.productId', $product->id)
            ->assertJsonPath('data.items.1.productName', 'Axis')
            ->assertJsonPath('data.items.1.assignee', 'Dara')
            ->assertJsonPath('data.items.1.plan.title', 'Fix the invoice export')
            ->assertJsonPath('data.items.1.plan.estHours', 6.5);

        expect(ProjectTask::query()->count())->toBe(1);
    });

    it('rejects a plan item that has neither a task nor a title', function () {
        $this->actingAs(User::factory()->leader()->create())
            ->putJson(route('admin.api.daily-plans.update', '2026-12-02'), ['items' => [['user_id' => null]]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('items.0.title');
    });

    it('lists plan-only items in the Telegram message', function () {
        $plan = DailyPlan::factory()->create(['plan_date' => '2026-12-02']);
        DailyPlanItem::factory()->for($plan)->create(['project_task_id' => null, 'title' => 'Fix the invoice export', 'deadline' => '2026-12-03']);

        expect($plan->fresh()->toTelegramMessage())
            ->toContain('Other plans')
            ->toContain('Fix the invoice export')
            ->toContain('- Due: 3 Dec');
    });

    it('lists the other tasks under a plan in the Telegram message', function () {
        $plan = DailyPlan::factory()->create(['plan_date' => '2026-12-02']);
        DailyPlanItem::factory()->for($plan)->create([
            'project_task_id' => null,
            'title' => 'Fix the invoice export',
            'description' => "*Write the export query\n*Add a test",
        ]);

        expect($plan->fresh()->toTelegramMessage(DailyPlan::SCOPE_PLANS))
            ->toContain('Fix the invoice export')
            ->toContain('- Write the export query')
            ->toContain('- Add a test');
    });

    it('lists only tasks, not plans, when the plan is sent from the Tasks list', function () {
        $plan = DailyPlan::factory()->create(['plan_date' => '2026-12-02']);
        $task = ProjectTask::factory()->create(['name' => 'Build the export task']);
        DailyPlanItem::factory()->for($plan)->create(['project_task_id' => $task->id]);
        DailyPlanItem::factory()->for($plan)->create(['project_task_id' => null, 'title' => 'Fix the invoice export']);

        expect($plan->fresh()->toTelegramMessage(DailyPlan::SCOPE_TASKS))
            ->toContain('Build the export task')
            ->not->toContain('Fix the invoice export')
            ->not->toContain('Other plans')
            ->toContain('Total: 1 task');
    });

    it('includes linked task descriptions in the Telegram message', function () {
        $plan = DailyPlan::factory()->create(['plan_date' => '2026-12-02']);
        $task = ProjectTask::factory()->create([
            'name' => 'Build the export task',
            'description' => "Check the output\nConfirm <b>format</b>",
        ]);
        DailyPlanItem::factory()->for($plan)->create(['project_task_id' => $task->id]);

        expect($plan->fresh()->toTelegramMessage(DailyPlan::SCOPE_TASKS))
            ->toContain("- Description: Check the output\n      - Confirm &lt;b&gt;format&lt;/b&gt;");
    });

    it('posts a hand-written Telegram message for a plan exactly as typed, escaped', function () {
        $leader = User::factory()->leader()->create();

        $this->actingAs($leader)
            ->putJson(route('admin.api.daily-plans.update', '2026-12-02'), [
                'save_only' => true,
                'items' => [[
                    'title' => 'Implement controller endpoint',
                    'telegram_message' => "Implement controller endpoint\n• Add validation <b>now</b>",
                    'user_id' => null,
                ]],
            ])
            ->assertOk()
            ->assertJsonPath('data.items.0.plan.telegramMessage', "Implement controller endpoint\n• Add validation <b>now</b>");

        expect(DailyPlan::query()->sole()->toTelegramMessage(DailyPlan::SCOPE_PLANS))
            ->toContain("1. Implement controller endpoint\n      • Add validation &lt;b&gt;now&lt;/b&gt;");
    });

    it('sends the other tasks that were saved with a plan to Telegram', function () {
        $leader = User::factory()->leader()->create();

        $this->actingAs($leader)
            ->putJson(route('admin.api.daily-plans.update', '2026-12-02'), [
                'save_only' => true,
                'items' => [[
                    'title' => 'Fix the invoice export',
                    'description' => "*Write the export query\n*Add a test",
                    'user_id' => null,
                ]],
            ])
            ->assertOk()
            ->assertJsonPath('data.items.0.plan.description', "*Write the export query\n*Add a test");

        expect(DailyPlan::query()->sole()->toTelegramMessage(DailyPlan::SCOPE_PLANS))
            ->toContain('- Write the export query')
            ->toContain('- Add a test');
    });

    it('lists only plans, not tasks, when the plan is sent from the Plans list', function () {
        $plan = DailyPlan::factory()->create(['plan_date' => '2026-12-02']);
        $task = ProjectTask::factory()->create(['name' => 'Build the export task']);
        DailyPlanItem::factory()->for($plan)->create(['project_task_id' => $task->id]);
        DailyPlanItem::factory()->for($plan)->create(['project_task_id' => null, 'title' => 'Fix the invoice export']);

        expect($plan->fresh()->toTelegramMessage(DailyPlan::SCOPE_PLANS))
            ->toContain('Fix the invoice export')
            ->not->toContain('Build the export task')
            ->toContain('Total: 1 plan');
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

    it('lets a member who is not a leader save their own rows without touching anyone else’s', function () {
        $member = User::factory()->create();
        $colleague = User::factory()->create();
        $plan = DailyPlan::factory()->create(['plan_date' => '2026-12-02']);
        $colleagueItem = DailyPlanItem::factory()->for($plan)->create(['project_task_id' => null, 'title' => 'Colleague plan', 'user_id' => $colleague->id]);
        DailyPlanItem::factory()->for($plan)->create(['project_task_id' => null, 'title' => 'Old own plan', 'user_id' => $member->id]);
        $task = ProjectTask::factory()->create();

        $this->actingAs($member)
            ->putJson(route('admin.api.daily-plans.update', '2026-12-02'), ['save_only' => true, 'items' => [
                ['title' => 'Colleague plan changed', 'user_id' => $colleague->id],
                ['task_id' => $task->id, 'user_id' => $member->id],
                ['title' => 'Sneaky unassigned', 'user_id' => null],
            ]])
            ->assertOk();

        $items = DailyPlanItem::query()->orderBy('id')->get();
        expect($items)->toHaveCount(2)
            ->and($items->firstWhere('id', $colleagueItem->id)->title)->toBe('Colleague plan')
            ->and($items->where('user_id', $member->id)->pluck('project_task_id')->all())->toBe([$task->id]);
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

    it('sends one row on its own, and only that row is in the message', function () {
        $plan = DailyPlan::factory()->create(['plan_date' => '2026-12-02']);
        $task = ProjectTask::factory()->create(['name' => 'Build the export task']);
        DailyPlanItem::factory()->for($plan)->create(['project_task_id' => $task->id]);
        $planItem = DailyPlanItem::factory()->for($plan)->create(['project_task_id' => null, 'title' => 'Fix the invoice export']);

        $this->actingAs(User::factory()->leader()->create())
            ->postJson(route('admin.api.daily-plans.send', '2026-12-02'), ['item_id' => $planItem->id])
            ->assertOk();

        Queue::assertPushed(SendDailyPlanToTelegram::class, fn (SendDailyPlanToTelegram $job): bool => $job->itemId === $planItem->id);

        expect($plan->fresh()->toTelegramMessage(itemId: $planItem->id))
            ->toContain('Fix the invoice export')
            ->not->toContain('Build the export task')
            ->toContain('Total: 1 plan');
    });

    it('refuses to send a row that is not in the plan', function () {
        DailyPlan::factory()->create(['plan_date' => '2026-12-02']);
        $otherItem = DailyPlanItem::factory()->create();

        $this->actingAs(User::factory()->leader()->create())
            ->postJson(route('admin.api.daily-plans.send', '2026-12-02'), ['item_id' => $otherItem->id])
            ->assertNotFound();

        Queue::assertNothingPushed();
    });

    it('returns 404 when no plan was saved for the date', function () {
        $this->actingAs(User::factory()->leader()->create())
            ->postJson(route('admin.api.daily-plans.send', '2026-12-02'))
            ->assertNotFound();
    });

    it('lets a member who is not a leader send the plan or one of their own rows, but not a colleague’s row', function () {
        $member = User::factory()->create();
        $plan = DailyPlan::factory()->create(['plan_date' => '2026-12-02']);
        $own = DailyPlanItem::factory()->for($plan)->create(['project_task_id' => null, 'title' => 'Mine', 'user_id' => $member->id]);
        $other = DailyPlanItem::factory()->for($plan)->create(['project_task_id' => null, 'title' => 'Theirs', 'user_id' => User::factory()->create()->id]);

        $this->actingAs($member)->postJson(route('admin.api.daily-plans.send', '2026-12-02'))->assertOk();
        $this->actingAs($member)->postJson(route('admin.api.daily-plans.send', '2026-12-02'), ['item_id' => $own->id])->assertOk();
        $this->actingAs($member)->postJson(route('admin.api.daily-plans.send', '2026-12-02'), ['item_id' => $other->id])->assertForbidden();
    });
});

describe('copy text', function () {
    it('returns the Telegram message as plain text without HTML tags', function () {
        $plan = DailyPlan::factory()->create(['plan_date' => '2026-12-02']);
        DailyPlanItem::factory()->for($plan)->create(['project_task_id' => null, 'title' => 'Fix <b>invoices</b> & export']);

        $text = $this->actingAs(User::factory()->create())
            ->getJson(route('admin.api.daily-plans.text', ['date' => '2026-12-02', 'scope' => DailyPlan::SCOPE_PLANS]))
            ->assertOk()
            ->json('text');

        expect($text)
            ->toContain('Daily Plan — Wed 2 Dec 2026')
            ->toContain('Fix <b>invoices</b> & export')
            ->not->toContain('&amp;')
            ->not->toContain('<b>Daily Plan');
    });

    it('limits the text to one row when an item id is given', function () {
        $plan = DailyPlan::factory()->create(['plan_date' => '2026-12-02']);
        $item = DailyPlanItem::factory()->for($plan)->create(['project_task_id' => null, 'title' => 'First plan']);
        DailyPlanItem::factory()->for($plan)->create(['project_task_id' => null, 'title' => 'Second plan']);

        $this->actingAs(User::factory()->create())
            ->getJson(route('admin.api.daily-plans.text', ['date' => '2026-12-02', 'item_id' => $item->id]))
            ->assertOk()
            ->assertJsonPath('text', fn (string $text): bool => str_contains($text, 'First plan') && ! str_contains($text, 'Second plan'));
    });

    it('returns 404 when the date has no plan', function () {
        $this->actingAs(User::factory()->create())
            ->getJson(route('admin.api.daily-plans.text', '2026-12-09'))
            ->assertNotFound();
    });
});
