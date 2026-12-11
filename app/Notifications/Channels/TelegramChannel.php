<?php

namespace App\Notifications\Channels;

use App\Notifications\AxisNotification;
use App\Support\TelegramBot;
use Illuminate\Http\Client\ConnectionException;
use RuntimeException;

/**
 * Send a notification as a private Telegram message to the person's linked chat.
 * A failure is reported but never thrown, so it cannot stop the email or the bell.
 */
class TelegramChannel
{
    public function send(object $notifiable, AxisNotification $notification): void
    {
        $token = (string) config('services.telegram.bot_token');
        $chatId = $notifiable->telegram_chat_id ?? null;

        if ($token === '' || blank($chatId)) {
            return;
        }

        try {
            $response = TelegramBot::client($token)->post('sendMessage', [
                'chat_id' => $chatId,
                'text' => $notification->toTelegram($notifiable),
                'parse_mode' => 'HTML',
                'link_preview_options' => ['is_disabled' => true],
            ]);
        } catch (ConnectionException) {
            // The request URL contains the bot token, so the exception text is never reported.
            report(new RuntimeException('Telegram notification: could not reach Telegram.'));

            return;
        }

        if ($response->successful()) {
            return;
        }

        $description = (string) ($response->json('description') ?? 'HTTP '.$response->status());

        // The person blocked the bot or deleted the chat: stop trying until they link again.
        if ($response->status() === 403 || str_contains($description, 'chat not found')) {
            $notifiable->forceFill(['telegram_chat_id' => null])->save();
        }

        report(new RuntimeException('Telegram notification: '.$description));
    }
}
