<?php

namespace App\Http\Controllers;

use App\Enums\TelegramDeliveryStatus;
use App\Enums\WorkspacePermission;
use App\Http\Requests\SaveDailyPlanRequest;
use App\Http\Resources\DailyPlanResource;
use App\Jobs\SendDailyPlanToTelegram;
use App\Models\DailyPlan;
use App\Models\DailyPlanItem;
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
    private const RELATIONS = ['createdBy', 'items.assignee', 'items.product', 'items.tasks.module'];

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
     * Save the day's plans. Planners replace the whole plan and may post it to Telegram; other members add, change and
     * remove only their own rows and never post (the team plan is sent from the Team tab by a planner).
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

            $teamKeys = $plan->items()->where('in_team', true)
                ->when(! $planner, fn ($query) => $query->where('user_id', $actor->id))
                ->get()->map(fn (DailyPlanItem $old): string => $this->teamKey($old->user_id, $old->title, $old->product_id))->all();

            $offset = 0;
            if ($planner) {
                $plan->items()->delete();
            } else {
                $plan->items()->where('user_id', $actor->id)->delete();
                $offset = (int) $plan->items()->max('sort_order');
            }
            foreach (collect($items)->values() as $index => $item) {
                $created = $plan->items()->create([
                    'in_team' => in_array($this->teamKey($item['user_id'] ?? null, $item['title'], $item['product_id'] ?? null), $teamKeys, true),
                    'product_id' => $item['product_id'] ?? null,
                    'user_id' => $item['user_id'] ?? null,
                    'title' => $item['title'],
                    'description' => $item['description'] ?? null,
                    'telegram_message' => $item['telegram_message'] ?? null,
                    'assigned_by_id' => $item['assigned_by_id'] ?? null,
                    'start_date' => $item['start_date'] ?? null,
                    'deadline' => $item['deadline'] ?? null,
                    'est_hours' => $item['est_hours'] ?? null,
                    'sort_order' => $offset + $index + 1,
                ]);
                $created->tasks()->sync(collect($item['tasks'] ?? [])->mapWithKeys(fn (array $task): array => [
                    $task['id'] => ['sub_tasks' => $this->joinSubTasks($task['sub_tasks'] ?? [])],
                ])->all());
            }

            return $plan;
        });

        if ($planner && ! $request->boolean('save_only')) {
            $this->queueTelegramDelivery($plan, $this->telegramScope($request), null, $request->validated('message'));
        }

        return DailyPlanResource::make($plan->fresh(self::RELATIONS));
    }

    /**
     * Identifies a plan across a re-save, which recreates the rows, so a plan keeps its place in the team list.
     */
    private function teamKey(?int $userId, string $title, ?int $productId): string
    {
        return $userId.'|'.$productId.'|'.mb_strtolower(trim($title));
    }

    /**
     * Add saved plans of the day to the Team Plan list. Planners only.
     */
    public function addToTeam(Request $request, string $date): DailyPlanResource
    {
        $actor = $this->actingMember() ?? abort(403);
        abort_unless($actor->canAssignTasks(), 403);

        $plan = DailyPlan::query()->whereDate('plan_date', $this->planDate($date))->firstOrFail();
        $validated = $request->validate([
            'item_ids' => ['required', 'array', 'min:1', 'max:200'],
            'item_ids.*' => ['integer', 'distinct'],
        ]);
        $ids = $this->planItemIds($plan, $validated['item_ids']);

        $plan->items()->whereIn('id', $ids)->update(['in_team' => true]);

        return DailyPlanResource::make($plan->fresh(self::RELATIONS));
    }

    /**
     * Take one plan off the Team Plan list. The plan itself stays in the individual plan. Planners only.
     */
    public function removeFromTeam(string $date, int $item): DailyPlanResource
    {
        $actor = $this->actingMember() ?? abort(403);
        abort_unless($actor->canAssignTasks(), 403);

        $plan = DailyPlan::query()->whereDate('plan_date', $this->planDate($date))->firstOrFail();
        abort_unless($plan->items()->whereKey($item)->exists(), 404);

        $plan->items()->whereKey($item)->update(['in_team' => false]);

        return DailyPlanResource::make($plan->fresh(self::RELATIONS));
    }

    /**
     * The sub tasks of a linked task, stored one per line.
     *
     * @param  list<string|null>  $subTasks
     */
    private function joinSubTasks(array $subTasks): ?string
    {
        $lines = array_values(array_filter(array_map(fn (?string $line): string => trim(preg_replace('/\s+/', ' ', (string) $line) ?? ''), $subTasks)));

        return $lines === [] ? null : implode("\n", $lines);
    }

    /**
     * Send the saved plan, or the plans ticked in the Team tab, to the Telegram group. Planners only.
     */
    public function send(Request $request, string $date): DailyPlanResource
    {
        $actor = $this->actingMember() ?? abort(403);
        abort_unless($actor->canAssignTasks(), 403);

        $plan = DailyPlan::query()->whereDate('plan_date', $this->planDate($date))->firstOrFail();

        $validated = $request->validate([
            'item_id' => ['nullable', 'integer'],
            'item_ids' => ['nullable', 'array', 'min:1', 'max:200'],
            'item_ids.*' => ['integer', 'distinct'],
            'message' => ['nullable', 'string', 'max:'.DailyPlan::TELEGRAM_MESSAGE_LIMIT],
        ]);
        $itemId = $validated['item_id'] ?? null;
        abort_if($itemId !== null && ! $plan->items()->whereKey($itemId)->exists(), 404);
        $itemIds = $this->planItemIds($plan, $validated['item_ids'] ?? null);

        $this->queueTelegramDelivery($plan, $this->telegramScope($request), $itemId, $validated['message'] ?? null, $itemIds);

        return DailyPlanResource::make($plan->fresh(self::RELATIONS));
    }

    /**
     * The plan's Telegram message as plain text, to copy and paste into any chat.
     */
    public function copyText(Request $request, string $date): JsonResponse
    {
        $plan = DailyPlan::query()->whereDate('plan_date', $this->planDate($date))->firstOrFail();

        $validated = $request->validate([
            'item_id' => ['nullable', 'integer'],
            'item_ids' => ['nullable', 'array', 'min:1', 'max:200'],
            'item_ids.*' => ['integer', 'distinct'],
        ]);
        $itemId = $validated['item_id'] ?? null;
        abort_if($itemId !== null && ! $plan->items()->whereKey($itemId)->exists(), 404);
        $itemIds = $this->planItemIds($plan, $validated['item_ids'] ?? null);

        return response()->json(['text' => $plan->toPlainTelegramText($this->telegramScope($request), $itemId, $itemIds)]);
    }

    /**
     * The plans ticked in the Team tab: every id has to be a plan of this day, otherwise the request is a 404.
     *
     * @param  list<int>|null  $itemIds
     * @return list<int>|null
     */
    private function planItemIds(DailyPlan $plan, ?array $itemIds): ?array
    {
        if ($itemIds === null) {
            return null;
        }

        $ids = array_values(array_unique(array_map('intval', $itemIds)));
        abort_if($plan->items()->whereIn('id', $ids)->count() !== count($ids), 404);

        return $ids;
    }

    /**
     * What the Telegram message lists: the plans as a list, or the whole day as one report.
     */
    private function telegramScope(Request $request): string
    {
        $scope = $request->input('scope');

        return in_array($scope, [DailyPlan::SCOPE_PLANS, DailyPlan::SCOPE_REPORT], true) ? $scope : DailyPlan::SCOPE_ALL;
    }

    /**
     * Queue the Telegram post, or record right away that the bot is not set up.
     */
    private function queueTelegramDelivery(DailyPlan $plan, string $scope = DailyPlan::SCOPE_ALL, ?int $itemId = null, ?string $customText = null, ?array $itemIds = null): void
    {
        if (! SendDailyPlanToTelegram::isConfigured()) {
            $plan->forceFill([
                'telegram_status' => TelegramDeliveryStatus::Failed,
                'telegram_error' => 'Telegram is not set up. Add TELEGRAM_BOT_TOKEN and TELEGRAM_DAILY_PLAN_CHAT_ID to .env.',
            ])->save();

            return;
        }

        $plan->forceFill(['telegram_status' => TelegramDeliveryStatus::Sending, 'telegram_error' => null])->save();

        SendDailyPlanToTelegram::dispatch($plan, $scope, $itemId, $customText, $itemIds);
    }

    /**
     * Members limited to their own records only see the plans they are in or gave out.
     */
    private function withVisibleItems(DailyPlan $plan): DailyPlan
    {
        $user = $this->actingMember();

        if ($user === null || ! $user->hasWorkspaceRole() || $user->hasWorkspacePermission(WorkspacePermission::RecordsViewAll)) {
            return $plan;
        }

        return $plan->setRelation('items', $plan->items->filter(fn (DailyPlanItem $item): bool => $item->user_id === $user->id
            || $item->assigned_by_id === $user->id)->values());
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
