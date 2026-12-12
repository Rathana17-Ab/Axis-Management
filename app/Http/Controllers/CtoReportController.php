<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreCtoReportRequest;
use App\Http\Requests\UpdateCtoReportRequest;
use App\Http\Resources\CtoReportResource;
use App\Models\CtoReport;
use App\Models\User;
use App\Notifications\ReportFiled;
use App\Support\TelegramBot;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class CtoReportController extends Controller
{
    private const DEFAULT_RECIPIENT = 'Dear Bong and team';

    private const DEFAULT_BLOCKER = 'None';

    private const DEFAULT_HOURS = 8;

    private const UNKNOWN_HANDLER = 'Unknown Developer';

    /**
     * Submit a daily or weekly CTO standup report as the acting team member.
     *
     * Filing a report is a personal action available to every signed-in member;
     * managing existing reports remains guarded by the record gates below.
     */
    public function store(StoreCtoReportRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $actingMember = $this->actingMember();
        $fields = $this->normalizeReportFields($validated, true, $actingMember?->name);
        $fields['user_id'] = $actingMember?->id;

        $report = CtoReport::create($fields);

        User::query()->leaders()->whereKeyNot($actingMember?->id ?? 0)->get()
            ->each(fn (User $leader) => $leader->notify(new ReportFiled($report)));

        return CtoReportResource::make($report)->response()->setStatusCode(201);
    }

    /**
     * Display a specific report.
     */
    public function show(CtoReport $report): JsonResponse
    {
        $this->authorizeWorkspaceRecord('view-record', $report);

        return CtoReportResource::make($report)->response();
    }

    /**
     * Update an existing report.
     */
    public function update(UpdateCtoReportRequest $request, CtoReport $report): JsonResponse
    {
        $this->authorizeReportEdit($report);
        $this->authorizeWorkspaceRecord('update-record', $report);

        $report->update(
            $this->normalizeReportFields($request->validated(), false, $this->actingMember()?->name)
        );

        return CtoReportResource::make($report->fresh())->response();
    }

    /**
     * Remove the specified report from storage.
     */
    public function destroy(CtoReport $report): JsonResponse
    {
        $this->authorizeReportEdit($report);
        $this->authorizeWorkspaceRecord('update-record', $report);

        $report->delete();

        return response()->json([
            'success' => true,
            'message' => 'Report deleted successfully.',
        ]);
    }

    /**
     * Post the report to the team's Telegram group. Like editing, only its author, the person it was filed for, or a leader can send it.
     */
    public function sendToTelegram(CtoReport $report): JsonResponse
    {
        $this->authorizeReportEdit($report);

        $token = config('services.telegram.bot_token');
        // Falls back to the daily plan chat, so it also works while an older cached config has no report chat yet.
        $chatId = config('services.telegram.report_chat_id') ?: config('services.telegram.daily_plan_chat_id');

        if (blank($token) || blank($chatId)) {
            return response()->json(['message' => 'Telegram is not set up. Add TELEGRAM_BOT_TOKEN and TELEGRAM_DAILY_PLAN_CHAT_ID to .env.'], 422);
        }

        try {
            $response = TelegramBot::client($token)
                ->post('sendMessage', [
                    'chat_id' => $chatId,
                    'text' => $report->toTelegramMessage(),
                    'parse_mode' => 'HTML',
                    'link_preview_options' => ['is_disabled' => true],
                ]);
        } catch (ConnectionException) {
            // The request URL contains the bot token, so the exception text is never shown.
            return response()->json(['message' => 'Could not reach Telegram. Try again later.'], 502);
        }

        if (! $response->successful()) {
            return response()->json(['message' => 'Telegram: '.($response->json('description') ?? 'HTTP '.$response->status())], 502);
        }

        return response()->json(['success' => true, 'message' => 'Report sent to Telegram.']);
    }

    /**
     * A report may only be changed by its author or by a leader.
     *
     * @throws AuthorizationException
     */
    private function authorizeReportEdit(CtoReport $report): void
    {
        Gate::authorize('update-report', $report);
    }

    /**
     * Keep not-null columns valid while preserving partial updates.
     *
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    private function normalizeReportFields(array $validated, bool $applyDefaults, ?string $actingName): array
    {
        $hasField = fn (string $key): bool => $applyDefaults || array_key_exists($key, $validated);

        if ($hasField('recipient') && ! filled($validated['recipient'] ?? null)) {
            $validated['recipient'] = self::DEFAULT_RECIPIENT;
        }

        if ($hasField('report_date') && ! filled($validated['report_date'] ?? null)) {
            $validated['report_date'] = today();
        }

        if ($hasField('handler_name') && ! filled($validated['handler_name'] ?? null)) {
            $validated['handler_name'] = $actingName ?? self::UNKNOWN_HANDLER;
        }

        if ($hasField('blocker') && ! filled($validated['blocker'] ?? null)) {
            $validated['blocker'] = self::DEFAULT_BLOCKER;
        }

        if ($hasField('hours_logged') && ! filled($validated['hours_logged'] ?? null)) {
            $validated['hours_logged'] = self::DEFAULT_HOURS;
        }

        return $validated;
    }
}
