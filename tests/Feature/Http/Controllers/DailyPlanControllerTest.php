<?php

use App\Enums\TelegramDeliveryStatus;
use App\Enums\WorkspaceRole;
use App\Http\Middleware\VerifyCsrfToken;
use App\Jobs\SendDailyPlanToTelegram;
use App\Models\DailyPlan;
use App\Models\DailyPlanItem;
use App\Models\Module;
use App\Models\ProjectTask;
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

    it('returns the saved plans and Telegram status for the date', function () {
        $assignee = User::factory()->create(['name' => 'Dara']);
        $plan = DailyPlan::factory()->sent()->create(['plan_date' => '2026-12-02']);
        DailyPlanItem::factory()->for($plan)->create(['user_id' => $assignee->id, 'title' => 'Fix the invoice export']);

        $this->actingAs(User::factory()->create())
            ->getJson(route('admin.api.daily-plans.show', '2026-12-02'))
            ->assertOk()
            ->assertJsonPath('data.date', '2026-12-02')
            ->assertJsonPath('data.telegram.status', 'sent')
            ->assertJsonPath('data.items.0.plan.title', 'Fix the invoice export')
            ->assertJsonPath('data.items.0.assignee', 'Dara');
    });

    it('never lists a row saved against a product task', function () {
        $plan = DailyPlan::factory()->create(['plan_date' => '2026-12-02']);
        DailyPlanItem::factory()->for($plan)->forTask()->create();
        DailyPlanItem::factory()->for($plan)->create(['title' => 'A real plan']);

        $this->actingAs(User::factory()->create())
            ->getJson(route('admin.api.daily-plans.show', '2026-12-02'))
            ->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.plan.title', 'A real plan');

        expect(DailyPlanItem::query()->count())->toBe(2);
    });

    it('shows a member limited to their own records only the plans they are in or gave out', function () {
        $this->seed(SalesAccessSeeder::class);
        $member = User::factory()->create();
        $member->roles()->attach(Role::query()->where('slug', WorkspaceRole::SalesPerson->value)->firstOrFail());

        $plan = DailyPlan::factory()->create(['plan_date' => '2026-12-02']);
        DailyPlanItem::factory()->for($plan)->create(['user_id' => $member->id, 'title' => 'Mine']);
        DailyPlanItem::factory()->for($plan)->create(['assigned_by_id' => $member->id, 'title' => 'Gave out']);
        DailyPlanItem::factory()->for($plan)->create(['title' => 'Someone else']);

        $response = $this->actingAs($member)
            ->getJson(route('admin.api.daily-plans.show', '2026-12-02'))
            ->assertOk();

        expect(collect($response->json('data.items'))->pluck('plan.title')->sort()->values()->all())->toBe(['Gave out', 'Mine']);
    });

    it('returns 404 for a date that does not exist', function () {
        $this->actingAs(User::factory()->create())
            ->getJson(route('admin.api.daily-plans.show', '2026-02-30'))
            ->assertNotFound();
    });
});

describe('update', function () {
    it('saves the plans in order and queues the Telegram post', function () {
        $leader = User::factory()->leader()->create(['name' => 'Sopheak']);
        $assignee = User::factory()->create();

        $this->actingAs($leader)
            ->putJson(route('admin.api.daily-plans.update', '2026-12-02'), [
                'items' => [
                    ['title' => 'Second plan first', 'user_id' => $assignee->id],
                    ['title' => 'First plan second', 'user_id' => null],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('data.createdBy', 'Sopheak')
            ->assertJsonPath('data.telegram.status', 'sending')
            ->assertJsonPath('data.items.0.plan.title', 'Second plan first')
            ->assertJsonPath('data.items.0.userId', $assignee->id)
            ->assertJsonPath('data.items.1.plan.title', 'First plan second');

        $plan = DailyPlan::query()->sole();
        Queue::assertPushed(SendDailyPlanToTelegram::class, fn (SendDailyPlanToTelegram $job): bool => $job->dailyPlan->is($plan));
    });

    it('posts a message edited in the preview as typed when saving and sending', function () {
        $leader = User::factory()->leader()->create();

        $this->actingAs($leader)
            ->putJson(route('admin.api.daily-plans.update', '2026-12-02'), [
                'scope' => 'report',
                'message' => 'Dear bong, edited in the preview',
                'items' => [['title' => 'Fix the invoice export']],
            ])
            ->assertOk();

        Queue::assertPushed(SendDailyPlanToTelegram::class, fn (SendDailyPlanToTelegram $job): bool => $job->customText === 'Dear bong, edited in the preview');
    });

    it('saves a plan with its product, people, dates and hours', function () {
        $leader = User::factory()->leader()->create();
        $assignee = User::factory()->create(['name' => 'Dara']);
        $product = Module::factory()->create(['name' => 'Axis']);

        $this->actingAs($leader)
            ->putJson(route('admin.api.daily-plans.update', '2026-12-02'), [
                'save_only' => true,
                'items' => [[
                    'product_id' => $product->id,
                    'title' => 'Fix the invoice export',
                    'description' => "*Fix the invoice export\n- Add a test",
                    'user_id' => $assignee->id,
                    'assigned_by_id' => $leader->id,
                    'start_date' => '2026-12-02',
                    'deadline' => '2026-12-03',
                    'est_hours' => 6.5,
                ]],
            ])
            ->assertOk()
            ->assertJsonPath('data.items.0.productId', $product->id)
            ->assertJsonPath('data.items.0.productName', 'Axis')
            ->assertJsonPath('data.items.0.assignee', 'Dara')
            ->assertJsonPath('data.items.0.plan.title', 'Fix the invoice export')
            ->assertJsonPath('data.items.0.plan.estHours', 6.5);
    });

    it('does not save a product task as a plan row', function () {
        $task = ProjectTask::factory()->create();

        $this->actingAs(User::factory()->leader()->create())
            ->putJson(route('admin.api.daily-plans.update', '2026-12-02'), [
                'save_only' => true,
                'items' => [['task_id' => $task->id, 'user_id' => null]],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('items.0.title');

        expect(DailyPlanItem::query()->count())->toBe(0);
    });

    it('rejects a plan without a title', function () {
        $this->actingAs(User::factory()->leader()->create())
            ->putJson(route('admin.api.daily-plans.update', '2026-12-02'), ['items' => [['user_id' => null]]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('items.0.title');
    });

    it('lists the plans in the Telegram message', function () {
        $plan = DailyPlan::factory()->create(['plan_date' => '2026-12-02']);
        DailyPlanItem::factory()->for($plan)->create(['title' => 'Fix the invoice export', 'deadline' => '2026-12-03']);

        expect($plan->fresh()->toTelegramMessage())
            ->toContain('Plans')
            ->toContain('Fix the invoice export')
            ->toContain('- Due: 3 Dec')
            ->toContain('Total: 1 plan');
    });

    it('lists the other tasks under a plan in the Telegram message', function () {
        $plan = DailyPlan::factory()->create(['plan_date' => '2026-12-02']);
        DailyPlanItem::factory()->for($plan)->create([
            'title' => 'Fix the invoice export',
            'description' => "*Write the export query\n*Add a test",
        ]);

        expect($plan->fresh()->toTelegramMessage(DailyPlan::SCOPE_PLANS))
            ->toContain('Fix the invoice export')
            ->toContain('- Write the export query')
            ->toContain('- Add a test');
    });

    it('leaves a row saved against a product task out of the Telegram message', function () {
        $plan = DailyPlan::factory()->create(['plan_date' => '2026-12-02']);
        $task = ProjectTask::factory()->create(['name' => 'Build the export task']);
        DailyPlanItem::factory()->for($plan)->forTask($task)->create();
        DailyPlanItem::factory()->for($plan)->create(['title' => 'Fix the invoice export']);

        expect($plan->fresh()->toTelegramMessage())
            ->toContain('Fix the invoice export')
            ->not->toContain('Build the export task')
            ->toContain('Total: 1 plan');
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

    it('replaces the earlier plans when the plan is saved again', function () {
        $plan = DailyPlan::factory()->sent()->create(['plan_date' => '2026-12-02']);
        DailyPlanItem::factory()->for($plan)->count(2)->create();

        $this->actingAs(User::factory()->leader()->create())
            ->putJson(route('admin.api.daily-plans.update', '2026-12-02'), ['items' => [['title' => 'The only plan']]])
            ->assertOk()
            ->assertJsonCount(1, 'data.items');

        expect(DailyPlan::query()->count())->toBe(1)
            ->and($plan->items()->pluck('title')->all())->toBe(['The only plan'])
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

    it('still requires a plan when saving to send to Telegram', function () {
        $this->actingAs(User::factory()->leader()->create())
            ->putJson(route('admin.api.daily-plans.update', '2026-12-02'), ['items' => []])
            ->assertJsonValidationErrors('items');
    });

    it('saves the plan but reports that Telegram is not set up', function () {
        config(['services.telegram.bot_token' => null]);

        $this->actingAs(User::factory()->leader()->create())
            ->putJson(route('admin.api.daily-plans.update', '2026-12-02'), ['items' => [['title' => 'Fix the invoice export']]])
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
        $colleagueItem = DailyPlanItem::factory()->for($plan)->create(['title' => 'Colleague plan', 'user_id' => $colleague->id]);
        DailyPlanItem::factory()->for($plan)->create(['title' => 'Old own plan', 'user_id' => $member->id]);

        $this->actingAs($member)
            ->putJson(route('admin.api.daily-plans.update', '2026-12-02'), ['save_only' => true, 'items' => [
                ['title' => 'Colleague plan changed', 'user_id' => $colleague->id],
                ['title' => 'New own plan', 'user_id' => $member->id],
                ['title' => 'Sneaky unassigned', 'user_id' => null],
            ]])
            ->assertOk();

        $items = DailyPlanItem::query()->orderBy('id')->get();
        expect($items)->toHaveCount(2)
            ->and($items->firstWhere('id', $colleagueItem->id)->title)->toBe('Colleague plan')
            ->and($items->where('user_id', $member->id)->pluck('title')->all())->toBe(['New own plan']);
    });

    it('never posts to Telegram when a member who is not a leader saves their plans', function () {
        $member = User::factory()->create();

        $this->actingAs($member)
            ->putJson(route('admin.api.daily-plans.update', '2026-12-02'), ['items' => [['title' => 'My plan', 'user_id' => $member->id]]])
            ->assertOk()
            ->assertJsonCount(1, 'data.items');

        Queue::assertNothingPushed();
    });

    it('rejects an invalid list of assignments', function (Closure $items, string $errorKey) {
        $this->actingAs(User::factory()->leader()->create())
            ->putJson(route('admin.api.daily-plans.update', '2026-12-02'), ['items' => $items()])
            ->assertUnprocessable()
            ->assertJsonValidationErrors($errorKey);

        expect(DailyPlan::query()->count())->toBe(0);
    })->with([
        'no plans' => [fn (): array => [], 'items'],
        'a plan without a title' => [fn (): array => [['user_id' => null]], 'items.0.title'],
        'an inactive assignee' => [fn (): array => [[
            'title' => 'Fix the invoice export',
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
        DailyPlanItem::factory()->for($plan)->create(['title' => 'Build the export']);
        $planItem = DailyPlanItem::factory()->for($plan)->create(['title' => 'Fix the invoice export']);

        $this->actingAs(User::factory()->leader()->create())
            ->postJson(route('admin.api.daily-plans.send', '2026-12-02'), ['item_id' => $planItem->id])
            ->assertOk();

        Queue::assertPushed(SendDailyPlanToTelegram::class, fn (SendDailyPlanToTelegram $job): bool => $job->itemId === $planItem->id);

        expect($plan->fresh()->toTelegramMessage(itemId: $planItem->id))
            ->toContain('Fix the invoice export')
            ->not->toContain('Build the export')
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

    it('does not let a member who is not a leader send anything to Telegram', function () {
        $member = User::factory()->create();
        $plan = DailyPlan::factory()->create(['plan_date' => '2026-12-02']);
        $own = DailyPlanItem::factory()->for($plan)->create(['title' => 'Mine', 'user_id' => $member->id]);

        $this->actingAs($member)->postJson(route('admin.api.daily-plans.send', '2026-12-02'))->assertForbidden();
        $this->actingAs($member)->postJson(route('admin.api.daily-plans.send', '2026-12-02'), ['item_id' => $own->id])->assertForbidden();
        $this->actingAs($member)->postJson(route('admin.api.daily-plans.send', '2026-12-02'), ['item_ids' => [$own->id]])->assertForbidden();

        Queue::assertNothingPushed();
    });

    it('sends the plans ticked in the Team tab and leaves the others out of the message', function () {
        $plan = DailyPlan::factory()->create(['plan_date' => '2026-12-02']);
        $first = DailyPlanItem::factory()->for($plan)->create(['title' => 'Fix the invoice export']);
        DailyPlanItem::factory()->for($plan)->create(['title' => 'Update the website']);

        $this->actingAs(User::factory()->leader()->create())
            ->postJson(route('admin.api.daily-plans.send', '2026-12-02'), ['scope' => 'report', 'item_ids' => [$first->id]])
            ->assertOk();

        Queue::assertPushed(SendDailyPlanToTelegram::class, fn (SendDailyPlanToTelegram $job): bool => $job->itemIds === [$first->id]);

        expect($plan->fresh()->toPlainTelegramText(DailyPlan::SCOPE_REPORT, null, [$first->id]))
            ->toContain('Fix the invoice export')
            ->not->toContain('Update the website');
    });

    it('refuses to send plans that are not in this day', function () {
        DailyPlan::factory()->create(['plan_date' => '2026-12-02']);
        $otherDayItem = DailyPlanItem::factory()->create();

        $this->actingAs(User::factory()->leader()->create())
            ->postJson(route('admin.api.daily-plans.send', '2026-12-02'), ['scope' => 'report', 'item_ids' => [$otherDayItem->id]])
            ->assertNotFound();

        Queue::assertNothingPushed();
    });
});

describe('copy text', function () {
    it('returns the Telegram message as plain text without HTML tags', function () {
        $plan = DailyPlan::factory()->create(['plan_date' => '2026-12-02']);
        DailyPlanItem::factory()->for($plan)->create(['title' => 'Fix <b>invoices</b> & export']);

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
        $item = DailyPlanItem::factory()->for($plan)->create(['title' => 'First plan']);
        DailyPlanItem::factory()->for($plan)->create(['title' => 'Second plan']);

        $this->actingAs(User::factory()->create())
            ->getJson(route('admin.api.daily-plans.text', ['date' => '2026-12-02', 'item_id' => $item->id]))
            ->assertOk()
            ->assertJsonPath('text', fn (string $text): bool => str_contains($text, 'First plan') && ! str_contains($text, 'Second plan'));
    });

    it('limits the text to the plans ticked in the Team tab', function () {
        $plan = DailyPlan::factory()->create(['plan_date' => '2026-12-02']);
        $item = DailyPlanItem::factory()->for($plan)->create(['title' => 'First plan']);
        DailyPlanItem::factory()->for($plan)->create(['title' => 'Second plan']);

        $this->actingAs(User::factory()->create())
            ->getJson(route('admin.api.daily-plans.text', ['date' => '2026-12-02', 'scope' => 'report', 'item_ids' => [$item->id]]))
            ->assertOk()
            ->assertJsonPath('text', fn (string $text): bool => str_contains($text, 'First plan') && ! str_contains($text, 'Second plan'));
    });

    it('returns 404 when the date has no plan', function () {
        $this->actingAs(User::factory()->create())
            ->getJson(route('admin.api.daily-plans.text', '2026-12-09'))
            ->assertNotFound();
    });
});

describe('tasks added to a plan', function () {
    it('links real tasks to a plan, returns them and lists them in the group message', function () {
        $leader = User::factory()->leader()->create();
        $product = Module::factory()->create(['name' => 'Axis POS']);
        $task = ProjectTask::factory()->create(['module_id' => $product->id, 'name' => 'Build refund screen']);

        $response = $this->actingAs($leader)
            ->putJson(route('admin.api.daily-plans.update', '2026-12-12'), [
                'save_only' => true,
                'items' => [[
                    'title' => 'POS work',
                    'user_id' => $leader->id,
                    'tasks' => [['id' => $task->id, 'sub_tasks' => ['Design the form', ' ', 'Wire the API']]],
                ]],
            ])
            ->assertOk()
            ->assertJsonPath('data.items.0.tasks.0.id', $task->id)
            ->assertJsonPath('data.items.0.tasks.0.name', 'Build refund screen')
            ->assertJsonPath('data.items.0.tasks.0.productName', 'Axis POS')
            ->assertJsonPath('data.items.0.tasks.0.subTasks', ['Design the form', 'Wire the API']);

        $this->actingAs($leader)
            ->getJson(route('admin.api.daily-plans.text', '2026-12-12').'?scope=report')
            ->assertOk()
            ->assertJsonPath('text', fn (string $text): bool => str_contains($text, "  - Build refund screen\n    - Design the form\n    - Wire the API"));

        // Saving again with no tasks unlinks them.
        $this->actingAs($leader)
            ->putJson(route('admin.api.daily-plans.update', '2026-12-12'), [
                'save_only' => true,
                'items' => [['title' => 'POS work', 'user_id' => $leader->id]],
            ])
            ->assertJsonPath('data.items.0.tasks', []);
    });

    it('refuses a task that does not exist', function () {
        $this->actingAs(User::factory()->leader()->create())
            ->putJson(route('admin.api.daily-plans.update', '2026-12-12'), [
                'save_only' => true,
                'items' => [['title' => 'POS work', 'tasks' => [['id' => 999999]]]],
            ])
            ->assertJsonValidationErrors('items.0.tasks.0.id');
    });
});

it('does not mistake the greeting for a department when a plan names none', function () {
    $leader = User::factory()->leader()->create(['name' => 'Dara']);
    $plan = DailyPlan::factory()->create(['plan_date' => '2026-12-12']);
    DailyPlanItem::factory()->for($plan)->create([
        'user_id' => $leader->id,
        'title' => 'POS work',
        'telegram_message' => "Dear Bong please check activity plan:\nTeam on 12-Dec-2026\n\n1. Dara\n• POS work",
    ]);

    $this->actingAs($leader)
        ->getJson(route('admin.api.daily-plans.text', '2026-12-12').'?scope=report')
        ->assertOk()
        ->assertJsonPath('text', fn (string $text): bool => ! str_contains($text, 'Dear Bong please check activity plan: team on'));
});

describe('team list', function () {
    it('lets a planner add a saved plan to the team list and take it off again', function () {
        $leader = User::factory()->leader()->create();
        $plan = DailyPlan::factory()->create(['plan_date' => '2026-12-12']);
        $item = DailyPlanItem::factory()->for($plan)->create(['user_id' => $leader->id]);
        $other = DailyPlanItem::factory()->for($plan)->create();

        $this->actingAs($leader)
            ->postJson(route('admin.api.daily-plans.team.add', '2026-12-12'), ['item_ids' => [$item->id]])
            ->assertOk()
            ->assertJsonPath('data.items.0.inTeam', true)
            ->assertJsonPath('data.items.1.inTeam', false);

        $this->deleteJson(route('admin.api.daily-plans.team.remove', ['2026-12-12', $item->id]))
            ->assertOk()
            ->assertJsonPath('data.items.0.inTeam', false);

        expect($other->fresh()->in_team)->toBeFalse();
    });

    it('keeps a plan on the team list when the day is saved again', function () {
        $leader = User::factory()->leader()->create();
        $plan = DailyPlan::factory()->create(['plan_date' => '2026-12-12']);
        DailyPlanItem::factory()->for($plan)->create(['user_id' => $leader->id, 'title' => 'POS work', 'in_team' => true]);

        $this->actingAs($leader)
            ->putJson(route('admin.api.daily-plans.update', '2026-12-12'), [
                'save_only' => true,
                'items' => [['title' => 'POS work', 'user_id' => $leader->id]],
            ])
            ->assertJsonPath('data.items.0.inTeam', true);
    });

    it('does not let a member change the team list', function () {
        $plan = DailyPlan::factory()->create(['plan_date' => '2026-12-12']);
        $item = DailyPlanItem::factory()->for($plan)->create();

        $this->actingAs(User::factory()->create())
            ->postJson(route('admin.api.daily-plans.team.add', '2026-12-12'), ['item_ids' => [$item->id]])
            ->assertForbidden();
    });
});
