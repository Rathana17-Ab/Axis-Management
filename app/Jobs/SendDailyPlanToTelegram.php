<?php

namespace App\Jobs;

use App\Enums\TelegramDeliveryStatus;
use App\Models\DailyPlan;
use App\Models\User;
use App\Notifications\DailyPlanPosted;
use App\Support\TelegramBot;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Post a saved daily plan to the team's Telegram group through the bot.
 * Every send is a new message, so the group is notified even when the plan is unchanged.
 */
class SendDailyPlanToTelegram implements ShouldQueue
{
    // The four traits together work on every supported Laravel version (older ones have no combined Queueable).
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * The number of times the job may be attempted.
     */
    public int $tries = 3;

    /**
     * Seconds to wait before retrying after a temporary failure.
     *
     * @var list<int>
     */
    public array $backoff = [10, 60];

    /**
     * The number of seconds the job can run before timing out.
     */
    public int $timeout = 40;

    /**
     * Create a new job instance.
     */
    public function __construct(public DailyPlan $dailyPlan, public string $scope = DailyPlan::SCOPE_ALL, public ?int $itemId = null, public ?string $customText = null, public ?array $itemIds = null) {}

    /**
     * Whether the bot token and group chat id are set.
     */
    public static function isConfigured(): bool
    {
        return filled(config('services.telegram.bot_token'))
            && filled(config('services.telegram.daily_plan_chat_id'));
    }

    /**
     * Send one plan at a time, so quick repeated saves are posted in order.
     *
     * @return list<object>
     */
    public function middleware(): array
    {
        return [(new WithoutOverlapping((string) $this->dailyPlan->id))->releaseAfter(10)->expireAfter(60)];
    }

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        if (! static::isConfigured()) {
            $this->fail(new RuntimeException('Telegram is not set up. Add TELEGRAM_BOT_TOKEN and TELEGRAM_DAILY_PLAN_CHAT_ID to .env.'));

            return;
        }

        // Saving a plan recreates its items, so a send queued for one item can outlive it: never post a stale or empty message.
        if ($this->itemId !== null && ! $this->dailyPlan->items()->whereKey($this->itemId)->exists()) {
            $this->fail(new RuntimeException('That plan was changed before it was sent. Send it again.'));

            return;
        }

        if ($this->itemIds !== null && ! $this->dailyPlan->items()->whereIn('id', $this->itemIds)->exists()) {
            $this->fail(new RuntimeException('Those plans were changed before they were sent. Send them again.'));

            return;
        }

        $payload = [
            'chat_id' => config('services.telegram.daily_plan_chat_id'),
            // A message edited in the preview is posted as typed (plain text, so it is escaped for HTML mode).
            'text' => filled($this->customText)
                ? htmlspecialchars(mb_substr(trim($this->customText), 0, DailyPlan::TELEGRAM_MESSAGE_LIMIT), ENT_QUOTES | ENT_HTML5, 'UTF-8')
                : $this->dailyPlan->toTelegramMessage($this->scope, $this->itemId, $this->itemIds),
            'parse_mode' => 'HTML',
            'link_preview_options' => ['is_disabled' => true],
        ];

        $response = $this->telegram()->post('sendMessage', $payload);

        if (! $response->successful()) {
            $this->failOrRetry($response);

            return;
        }

        $this->markSent((int) $response->json('result.message_id'));

        if ($this->itemId === null) {
            $this->notifyAssignees();
        }
    }

    /**
     * Tell each person in the plan that it was posted.
     */
    private function notifyAssignees(): void
    {
        $items = $this->dailyPlan->items()->get();

        if ($this->itemIds !== null) {
            $items = $items->whereIn('id', $this->itemIds)->values();
        }

        User::query()->whereIn('id', $items->pluck('user_id')->filter()->unique())->get()
            ->each(fn (User $person) => $person->notify(
                new DailyPlanPosted($this->dailyPlan, $items->where('user_id', $person->id)->count())
            ));
    }

    /**
     * Record the final failure so leaders see it and can retry from the Daily Plan page.
     */
    public function failed(?Throwable $exception): void
    {
        $this->dailyPlan->forceFill([
            'telegram_status' => TelegramDeliveryStatus::Failed,
            'telegram_error' => $this->safeErrorMessage($exception),
        ])->save();
    }

    /**
     * The Bot API client. The token is part of the URL, so it is never written to error messages.
     */
    private function telegram(): PendingRequest
    {
        return TelegramBot::client((string) config('services.telegram.bot_token'));
    }

    /**
     * Retry rate limits and server errors; stop at once on errors that a retry cannot fix (bad token, unknown chat).
     */
    private function failOrRetry(Response $response): void
    {
        $exception = new RuntimeException('Telegram: '.($response->json('description') ?? 'HTTP '.$response->status()));

        if ($response->clientError() && $response->status() !== 429) {
            $this->fail($exception);

            return;
        }

        throw $exception;
    }

    /**
     * Mark the plan as posted and remember the latest message.
     */
    private function markSent(int $messageId): void
    {
        $this->dailyPlan->forceFill([
            'telegram_status' => TelegramDeliveryStatus::Sent,
            'telegram_message_id' => $messageId,
            'telegram_error' => null,
            'telegram_sent_at' => now(),
        ])->save();
    }

    /**
     * A short error for the UI. Connection errors include the request URL, which contains the bot token.
     */
    private function safeErrorMessage(?Throwable $exception): string
    {
        $message = match (true) {
            $exception === null => 'Sending failed.',
            $exception instanceof RuntimeException => $exception->getMessage(),
            default => 'Could not reach Telegram. Try again later.',
        };

        $token = (string) config('services.telegram.bot_token');

        return Str::limit($token === '' ? $message : str_replace($token, '[token]', $message), 480);
    }
}
