<?php

namespace App\Jobs;

use App\Enums\TelegramDeliveryStatus;
use App\Models\DailyPlan;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Post a saved daily plan to the team's Telegram group through the bot,
 * or update the post that was already sent for that plan.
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
    public function __construct(public DailyPlan $dailyPlan) {}

    /**
     * Whether the bot token and group chat id are set.
     */
    public static function isConfigured(): bool
    {
        return filled(config('services.telegram.bot_token'))
            && filled(config('services.telegram.daily_plan_chat_id'));
    }

    /**
     * Send one plan at a time, so a quick second save edits the first post instead of posting twice.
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

        $payload = [
            'chat_id' => config('services.telegram.daily_plan_chat_id'),
            'text' => $this->dailyPlan->toTelegramMessage(),
            'parse_mode' => 'HTML',
            'link_preview_options' => ['is_disabled' => true],
        ];

        $messageId = $this->dailyPlan->telegram_message_id;

        if ($messageId !== null) {
            $response = $this->telegram()->post('editMessageText', [...$payload, 'message_id' => $messageId]);

            if ($response->successful() || $this->descriptionContains($response, 'message is not modified')) {
                $this->markSent($messageId);

                return;
            }

            // The earlier post was deleted from the group: post the plan again below.
            if (! $this->descriptionContains($response, 'message to edit not found')) {
                $this->failOrRetry($response);

                return;
            }
        }

        $response = $this->telegram()->post('sendMessage', $payload);

        if (! $response->successful()) {
            $this->failOrRetry($response);

            return;
        }

        $this->markSent((int) $response->json('result.message_id'));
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
        return Http::baseUrl('https://api.telegram.org/bot'.config('services.telegram.bot_token').'/')
            ->acceptJson()
            ->asJson()
            ->connectTimeout(5)
            ->timeout(15);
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
     * Whether Telegram's error description contains the given text.
     */
    private function descriptionContains(Response $response, string $text): bool
    {
        return Str::contains((string) $response->json('description'), $text, ignoreCase: true);
    }

    /**
     * Mark the plan as posted and remember the message, so later saves edit the same post.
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
