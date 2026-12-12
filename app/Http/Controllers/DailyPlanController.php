<?php

namespace App\Http\Controllers;

use App\Enums\TelegramDeliveryStatus;
use App\Enums\WorkspacePermission;
use App\Http\Requests\SaveDailyPlanRequest;
use App\Http\Resources\DailyPlanResource;
use App\Jobs\SendDailyPlanToTelegram;
use App\Models\DailyPlan;
use App\Models\DailyPlanItem;
use App\Models\ProjectTask;
use App\Models\RecordShare;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class DailyPlanController extends Controller
{
    /**
     * Relations returned with a plan.
     *
     * @var list<string>
     */
    private const RELATIONS = ['createdBy', 'items.assignee', 'items.task', 'items.product'];

    /**
     * The saved plan for a date, or `data: null` when none has been saved yet.
     */
    public function show(string $date): JsonResponse|DailyPlanResource
    {
        $plan = DailyPlan::query()
            ->whereDate('plan_date', $this->planDate($date))
            ->with(self::RELATIONS)
            ->first();

        if ($plan === null) {
            return response()->json(['data' => null]);
        }

        return DailyPlanResource::make($this->withVisibleItems($plan));
    }

    /**
     * Save the day's assignments and post or update the plan in Telegram.
     * Planners replace the whole plan; other members add, change and remove only their own rows.
     */
    public function update(SaveDailyPlanRequest $request, string $date): DailyPlanResource
    {
        $actor = $this->actingMember() ?? abort(403);
        $planner = $actor->canAssignTasks();

        $planDate = $this->planDate($date);
        $items = $request->validated('items');

        if (! $planner) {
            $items = collect($items)->filter(fn (array $item): bool => (int) ($item['user_id'] ?? 0) === $actor->id)->all();
        }

        $plan = DB::transaction(function () use ($planDate, $items, $actor, $planner): DailyPlan {
            $plan = DailyPlan::query()->whereDate('plan_date', $planDate)->lockForUpdate()->first()
                ?? new DailyPlan(['plan_date' => $planDate]);

            if ($planner || ! $plan->exists) {
                $plan->created_by_id = $actor->id;
            }
            $plan->save();

            $offset = 0;
            if ($planner) {
                $plan->items()->delete();
            } else {
                $plan->items()->where('user_id', $actor->id)->delete();
                $offset = (int) $plan->items()->max('sort_order');
            }
            $plan->items()->createMany(collect($items)->values()->map(fn (array $item, int $index): array => [
                'project_task_id' => $item['task_id'] ?? null,
                'product_id' => isset($item['task_id']) ? null : ($item['product_id'] ?? null),
                'user_id' => $item['user_id'] ?? null,
                'title' => isset($item['task_id']) ? null : $item['title'],
                'description' => isset($item['task_id']) ? null : ($item['description'] ?? null),
                'telegram_message' => isset($item['task_id']) ? null : ($item['telegram_message'] ?? null),
                'assigned_by_id' => isset($item['task_id']) ? null : ($item['assigned_by_id'] ?? null),
                'start_date' => isset($item['task_id']) ? null : ($item['start_date'] ?? null),
                'deadline' => isset($item['task_id']) ? null : ($item['deadline'] ?? null),
                'est_hours' => isset($item['task_id']) ? null : ($item['est_hours'] ?? null),
                'sort_order' => $offset + $index + 1,
            ])->all());

            return $plan;
        });

        if (! $request->boolean('save_only')) {
            $this->queueTelegramDelivery($plan, $this->telegramScope($request), null, $request->validated('message'));
        }

        return DailyPlanResource::make($plan->fresh(self::RELATIONS));
    }

    /**
     * Send the saved plan to Telegram again, e.g. after a failed delivery.
     */
    public function send(Request $request, string $date): DailyPlanResource
    {
        $actor = $this->actingMember() ?? abort(403);

        $plan = DailyPlan::query()->whereDate('plan_date', $this->planDate($date))->firstOrFail();

        $validated = $request->validate([
            'item_id' => ['nullable', 'integer'],
            'message' => ['nullable', 'string', 'max:'.DailyPlan::TELEGRAM_MESSAGE_LIMIT],
        ]);
        $itemId = $validated['item_id'] ?? null;
        abort_if($itemId !== null && ! $plan->items()->whereKey($itemId)->exists(), 404);
        // Members can post a whole day, or one of their own rows.
        abort_if($itemId !== null && ! $actor->canAssignTasks() && ! $plan->items()->whereKey($itemId)->where('user_id', $actor->id)->exists(), 403);

        $this->queueTelegramDelivery($plan, $this->telegramScope($request), $itemId, $validated['message'] ?? null);

        return DailyPlanResource::make($plan->fresh(self::RELATIONS));
    }

    /**
     * The plan's Telegram message as plain text, to copy and paste into any chat.
     */
    public function copyText(Request $request, string $date): JsonResponse
    {
        $plan = DailyPlan::query()->whereDate('plan_date', $this->planDate($date))->firstOrFail();

        $itemId = $request->validate(['item_id' => ['nullable', 'integer']])['item_id'] ?? null;
        abort_if($itemId !== null && ! $plan->items()->whereKey($itemId)->exists(), 404);

        return response()->json(['text' => $plan->toPlainTelegramText($this->telegramScope($request), $itemId)]);
    }

    /**
     * What the Telegram message lists: the plans, the tasks, or everything. It follows the list the leader sends from.
     */
    private function telegramScope(Request $request): string
    {
        $scope = $request->input('scope');

        return in_array($scope, [DailyPlan::SCOPE_PLANS, DailyPlan::SCOPE_TASKS, DailyPlan::SCOPE_REPORT], true) ? $scope : DailyPlan::SCOPE_ALL;
    }

    /**
     * Queue the Telegram post, or record right away that the bot is not set up.
     */
    private function queueTelegramDelivery(DailyPlan $plan, string $scope = DailyPlan::SCOPE_ALL, ?int $itemId = null, ?string $customText = null): void
    {
        if (! SendDailyPlanToTelegram::isConfigured()) {
            $plan->forceFill([
                'telegram_status' => TelegramDeliveryStatus::Failed,
                'telegram_error' => 'Telegram is not set up. Add TELEGRAM_BOT_TOKEN and TELEGRAM_DAILY_PLAN_CHAT_ID to .env.',
            ])->save();

            return;
        }

        $plan->forceFill(['telegram_status' => TelegramDeliveryStatus::Sending, 'telegram_error' => null])->save();

        SendDailyPlanToTelegram::dispatch($plan, $scope, $itemId, $customText);
    }

    /**
     * Members limited to their own and shared records only see those tasks in the plan.
     */
    private function withVisibleItems(DailyPlan $plan): DailyPlan
    {
        $user = $this->actingMember();

        if ($user === null || ! $user->hasWorkspaceRole() || $user->hasWorkspacePermission(WorkspacePermission::RecordsViewAll)) {
            return $plan;
        }

        $sharedTaskIds = RecordShare::idsByTypeFor($user)[(new ProjectTask)->getMorphClass()] ?? [];

        return $plan->setRelation('items', $plan->items->filter(fn (DailyPlanItem $item): bool => $item->user_id === $user->id
            || $item->assigned_by_id === $user->id
            || $item->task?->emp_id === $user->id
            || in_array($item->project_task_id, $sharedTaskIds, true))->values());
    }

    /**
     * The plan date from the URL; anything that is not a real calendar date is a 404.
     */
    private function planDate(string $date): string
    {
        abort_unless(Carbon::canBeCreatedFromFormat($date, 'Y-m-d') && Carbon::createFromFormat('Y-m-d', $date)->format('Y-m-d') === $date, 404);

        return $date;
    }
}
