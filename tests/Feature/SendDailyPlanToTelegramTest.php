<?php

use App\Enums\TaskPriority;
use App\Enums\TelegramDeliveryStatus;
use App\Jobs\SendDailyPlanToTelegram;
use App\Models\DailyPlan;
use App\Models\DailyPlanItem;
use App\Models\Module;
use App\Models\Project;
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
 * A plan for 2 Dec 2026 with one task, saved by Sopheak and assigned to Dara.
 */
function plannedDay(array $planAttributes = []): DailyPlan
{
    $module = Module::factory()->for(Project::factory()->create(['name' => 'EOT Axis']))->create(['name' => 'Axis <Sales>']);
    $task = ProjectTask::factory()->for($module)->create([
        'name' => 'Fix TL 04 filter',
        'priority' => TaskPriority::Medium,
        'deadline' => '2026-12-03',
    ]);
    $plan = DailyPlan::factory()->create([
        'plan_date' => '2026-12-02',
        'created_by_id' => User::factory()->leader()->create(['name' => 'Sopheak'])->id,
        ...$planAttributes,
    ]);
    DailyPlanItem::factory()->for($plan)->create([
        'project_task_id' => $task->id,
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
            '📋 <b>Daily Plan — Wed 2 Dec 2026</b>',
            'Assigned by: Sopheak',
            '',
            '🔹 <b>Axis &lt;Sales&gt;</b> (EOT Axis)',
            '  1. Fix TL 04 filter — Dara · 🟡 Medium · due 3 Dec',
            '',
            'Total: 1 task · 1 person',
        ]));
    expect($plan->fresh())
        ->telegram_status->toBe(TelegramDeliveryStatus::Sent)
        ->telegram_message_id->toBe(77)
        ->telegram_sent_at->not->toBeNull();
});

it('edits the existing post when the plan was sent before', function () {
    Http::fake(['*/editMessageText' => Http::response(['ok' => true, 'result' => ['message_id' => 501]])]);
    $plan = plannedDay(['telegram_message_id' => 501]);

    SendDailyPlanToTelegram::dispatchSync($plan);

    Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/editMessageText') && $request['message_id'] === 501);
    Http::assertNotSent(fn (Request $request): bool => str_ends_with($request->url(), '/sendMessage'));
    expect($plan->fresh()->telegram_status)->toBe(TelegramDeliveryStatus::Sent);
});

it('treats an unchanged post as sent', function () {
    Http::fake(['*/editMessageText' => Http::response(['ok' => false, 'description' => 'Bad Request: message is not modified'], 400)]);
    $plan = plannedDay(['telegram_message_id' => 501]);

    SendDailyPlanToTelegram::dispatchSync($plan);

    expect($plan->fresh())
        ->telegram_status->toBe(TelegramDeliveryStatus::Sent)
        ->telegram_message_id->toBe(501);
});

it('posts again when the earlier post was deleted from the group', function () {
    Http::fake([
        '*/editMessageText' => Http::response(['ok' => false, 'description' => 'Bad Request: message to edit not found'], 400),
        '*/sendMessage' => Http::response(['ok' => true, 'result' => ['message_id' => 902]]),
    ]);
    $plan = plannedDay(['telegram_message_id' => 501]);

    SendDailyPlanToTelegram::dispatchSync($plan);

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
    $module = Module::factory()->create();
    ProjectTask::factory()->for($module)->count(60)->create(['name' => str_repeat('Long task name ', 6)])
        ->each(fn (ProjectTask $task, int $index) => DailyPlanItem::factory()->for($plan)->create([
            'project_task_id' => $task->id,
            'sort_order' => $index + 1,
        ]));

    $message = $plan->toTelegramMessage();

    expect(mb_strlen($message))->toBeLessThanOrEqual(DailyPlan::TELEGRAM_MESSAGE_LIMIT)
        ->and($message)->toMatch('/…and \d+ more tasks in AXIS\./')
        ->and($message)->toEndWith('Total: 60 tasks · 60 people');
});
