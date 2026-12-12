<?php

use App\Enums\TelegramDeliveryStatus;
use App\Jobs\SendDailyPlanToTelegram;
use App\Models\DailyPlan;
use App\Models\DailyPlanItem;
use App\Models\Module;
use App\Models\ProjectTask;
use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    Http::preventStrayRequests();
    config([
        'services.telegram.bot_token' => '123:secret-token',
        'services.telegram.daily_plan_chat_id' => '-1001234567890',
    ]);
});

/**
 * A plan for 2 Dec 2026 with one plan, saved by Sopheak and assigned to Dara.
 */
function plannedDay(array $planAttributes = []): DailyPlan
{
    $leader = User::factory()->leader()->create(['name' => 'Sopheak']);
    $plan = DailyPlan::factory()->create([
        'plan_date' => '2026-12-02',
        'created_by_id' => $leader->id,
        ...$planAttributes,
    ]);
    DailyPlanItem::factory()->for($plan)->create([
        'product_id' => Module::factory()->create(['name' => 'Axis <Sales>'])->id,
        'title' => 'Fix TL 04 filter',
        'description' => '*Sub-task',
        'assigned_by_id' => $leader->id,
        'deadline' => '2026-12-03',
        'user_id' => User::factory()->create(['name' => 'Dara'])->id,
    ]);

    return $plan;
}

it('posts the plan to the group and remembers the message', function () {
    Http::fake(['api.telegram.org/bot123:secret-token/sendMessage' => Http::response(['ok' => true, 'result' => ['message_id' => 77]])]);
    $plan = plannedDay();

    SendDailyPlanToTelegram::dispatchSync($plan);

    Http::assertSent(fn (Request $request): bool => $request['chat_id'] === '-1001234567890'
        && $request['parse_mode'] === 'HTML'
        && $request['text'] === implode("\n", [
            '<b>Daily Plan — Wed 2 Dec 2026</b>',
            '',
            '<b>Plans</b>',
            '  1. Fix TL 04 filter',
            '      - Assigned by: Sopheak',
            '      - Assignee: Dara',
            '      - Due: 3 Dec',
            '      - Sub-task',
            '',
            'Total: 1 plan · 1 person',
        ]));
    expect($plan->fresh())
        ->telegram_status->toBe(TelegramDeliveryStatus::Sent)
        ->telegram_message_id->toBe(77)
        ->telegram_sent_at->not->toBeNull();
});

it('posts a new message every time, even when the plan was sent before and is unchanged', function () {
    Http::fake(['*/sendMessage' => Http::response(['ok' => true, 'result' => ['message_id' => 902]])]);
    $plan = plannedDay(['telegram_message_id' => 501]);

    SendDailyPlanToTelegram::dispatchSync($plan);

    Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/sendMessage'));
    Http::assertNotSent(fn (Request $request): bool => str_ends_with($request->url(), '/editMessageText'));
    expect($plan->fresh())
        ->telegram_status->toBe(TelegramDeliveryStatus::Sent)
        ->telegram_message_id->toBe(902);
});

it('records Telegram\'s reason when the bot cannot post', function () {
    Http::fake(['*/sendMessage' => Http::response(['ok' => false, 'description' => 'Bad Request: chat not found'], 400)]);
    $plan = plannedDay();

    SendDailyPlanToTelegram::dispatchSync($plan);

    expect($plan->fresh())
        ->telegram_status->toBe(TelegramDeliveryStatus::Failed)
        ->telegram_error->toBe('Telegram: Bad Request: chat not found')
        ->telegram_message_id->toBeNull();
});

it('throws on a temporary Telegram error so the queue retries', function () {
    Http::fake(['*/sendMessage' => Http::response(['ok' => false, 'description' => 'Too Many Requests: retry after 5'], 429)]);
    $plan = plannedDay();

    expect(fn () => SendDailyPlanToTelegram::dispatchSync($plan))
        ->toThrow(RuntimeException::class, 'Telegram: Too Many Requests: retry after 5');
});

it('does not reveal the bot token when Telegram cannot be reached', function () {
    Http::fake(fn () => throw new ConnectionException('cURL error 28: timed out for https://api.telegram.org/bot123:secret-token/sendMessage'));
    $plan = plannedDay();

    expect(fn () => SendDailyPlanToTelegram::dispatchSync($plan))->toThrow(ConnectionException::class);

    expect($plan->fresh())
        ->telegram_status->toBe(TelegramDeliveryStatus::Failed)
        ->telegram_error->toBe('Could not reach Telegram. Try again later.');
});

it('keeps a long plan within the Telegram message limit', function () {
    $plan = DailyPlan::factory()->create(['plan_date' => '2026-12-02']);
    DailyPlanItem::factory()->for($plan)->count(60)->sequence(fn ($sequence) => ['sort_order' => $sequence->index + 1])
        ->create(['title' => str_repeat('Long plan name ', 6)]);

    $message = $plan->toTelegramMessage();

    expect(mb_strlen($message))->toBeLessThanOrEqual(DailyPlan::TELEGRAM_MESSAGE_LIMIT)
        ->and($message)->toMatch('/…and \d+ more tasks in AXIS\./')
        ->and($message)->toEndWith('Total: 60 plans · 60 people');
});

it('never sends a row saved against a product task', function () {
    $plan = plannedDay();
    DailyPlanItem::factory()->for($plan)->forTask(ProjectTask::factory()->create(['name' => 'Old task row']))->create();

    expect($plan->fresh()->toPlainTelegramText())
        ->toContain('Fix TL 04 filter')
        ->not->toContain('Old task row')
        ->toContain('Total: 1 plan');
});

it('names who assigned each plan on its own row, not once for the whole plan', function () {
    $plan = plannedDay();
    DailyPlanItem::factory()->for($plan)->create([
        'title' => 'Second plan',
        'assigned_by_id' => User::factory()->leader()->create(['name' => 'Maco'])->id,
    ]);
    DailyPlanItem::factory()->for($plan)->create(['title' => 'Third plan', 'assigned_by_id' => null]);

    $text = $plan->fresh()->toPlainTelegramText();

    expect($text)
        ->not->toContain('Daily Plan — Wed 2 Dec 2026
Assigned by')
        ->toContain('Fix TL 04 filter
      - Assigned by: Sopheak
      - Assignee: Dara')
        ->toContain('Second plan')
        ->toContain('- Assigned by: Maco')
        ->toContain('- Assigned by: Not recorded');
});

it('writes the report format grouped by department and person', function () {
    $plan = DailyPlan::factory()->create(['plan_date' => '2026-12-09']);
    $module = Module::factory()->create(['name' => 'Axis Hotel PMS']);
    $thida = User::factory()->create(['name' => 'Thida', 'department' => 'ERP & Website']);
    $sales = User::factory()->create(['name' => 'Dara', 'department' => 'Sales']);

    DailyPlanItem::factory()->for($plan)->create([
        'product_id' => $module->id,
        'title' => 'Production Testing',
        'description' => "*Departure and checkout\n*Reporting",
        'user_id' => $thida->id,
    ]);
    DailyPlanItem::factory()->for($plan)->create([
        'user_id' => $sales->id,
        'title' => 'Follow up leads',
        'description' => '*Call the hotels',
        'telegram_message' => "Dear Madam please check:\nFollow up leads\nDepartment: Marketing",
    ]);

    $text = $plan->fresh()->toPlainTelegramText(DailyPlan::SCOPE_REPORT);

    expect($text)->toStartWith("Dear Madam please check:\nERP & Website team on")
        ->toContain("ERP & Website team on 09-Dec-2026\n\n1. Thida\n• Axis Hotel PMS : Production Testing\n  - Departure and checkout\n  - Reporting")
        ->toContain("Marketing team on 09-Dec-2026\n\n1. Dara\n• Follow up leads\n  - Call the hotels")
        ->toEndWith('Thank you');
});

it('takes the department of a hand-written plan from its "team on" line', function () {
    $plan = DailyPlan::factory()->create(['plan_date' => '2026-12-09']);
    $dara = User::factory()->create(['name' => 'Dara', 'department' => 'Sales']);

    DailyPlanItem::factory()->for($plan)->create([
        'user_id' => $dara->id,
        'title' => 'Production Testing',
        'description' => '*Reporting',
        'telegram_message' => "Dear Bong please check activity plan:\nERP & Website team on 09-Dec-2026\n\n1. Dara\n• Axis Hotel PMS : Production Testing\n  - Reporting",
    ]);

    expect($plan->fresh()->toPlainTelegramText(DailyPlan::SCOPE_REPORT))
        ->toContain("ERP & Website team on 09-Dec-2026\n\n1. Dara\n• Production Testing\n  - Reporting")
        ->not->toContain('Sales team');
});

it('posts a message edited in the preview as typed, escaped for Telegram', function () {
    Http::fake(['api.telegram.org/bot123:secret-token/sendMessage' => Http::response(['ok' => true, 'result' => ['message_id' => 78]])]);
    $plan = plannedDay();

    SendDailyPlanToTelegram::dispatchSync($plan, DailyPlan::SCOPE_REPORT, null, "Dear bong\nR&D team <ok>");

    Http::assertSent(fn (Request $request): bool => $request['text'] === "Dear bong\nR&amp;D team &lt;ok&gt;");
});

it('does not post anything when the plan item it was queued for no longer exists', function () {
    Http::fake();
    $plan = plannedDay();
    $staleItemId = $plan->items()->firstOrFail()->id;
    $plan->items()->delete();

    SendDailyPlanToTelegram::dispatchSync($plan, DailyPlan::SCOPE_ALL, $staleItemId);

    Http::assertNothingSent();
    expect($plan->fresh())
        ->telegram_status->toBe(TelegramDeliveryStatus::Failed)
        ->telegram_error->toBe('That plan was changed before it was sent. Send it again.');
});
