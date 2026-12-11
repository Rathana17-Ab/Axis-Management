<?php

namespace App\Services;

use App\Models\User;
use App\Support\TelegramBot;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Connects a person's Telegram chat to their AXIS account: they open the bot with a one-time code and send /start.
 */
class TelegramLinker
{
    private const CODE_MINUTES = 15;

    private const OFFSET_KEY = 'telegram-link:offset';

    /**
     * A one-time code the person sends to the bot as "/start CODE".
     */
    public function createCode(User $user): string
    {
        $code = Str::upper(Str::random(10));

        Cache::put('telegram-link:'.$code, $user->id, now()->addMinutes(self::CODE_MINUTES));

        return $code;
    }

    /**
     * The bot's @username, for the "open in Telegram" link. Null when Telegram is not set up or unreachable.
     */
    public function botUsername(): ?string
    {
        $token = (string) config('services.telegram.bot_token');

        if ($token === '') {
            return null;
        }

        return Cache::remember('telegram-link:bot-username', now()->addDay(), function () use ($token): ?string {
            try {
                return TelegramBot::client($token)->get('getMe')->json('result.username');
            } catch (ConnectionException) {
                return null;
            }
        });
    }

    /**
     * Read new messages sent to the bot and link every chat that sent a valid "/start CODE".
     *
     * @return int how many people were linked
     */
    public function syncPending(): int
    {
        $token = (string) config('services.telegram.bot_token');

        if ($token === '') {
            return 0;
        }

        $linked = 0;

        Cache::lock('telegram-link:sync', 30)->get(function () use ($token, &$linked): void {
            try {
                $response = TelegramBot::client($token)->get('getUpdates', [
                    'offset' => Cache::get(self::OFFSET_KEY, 0),
                    'timeout' => 0,
                    'allowed_updates' => json_encode(['message']),
                ]);
            } catch (ConnectionException) {
                return;
            }

            if (! $response->successful()) {
                return;
            }

            foreach ((array) $response->json('result', []) as $update) {
                Cache::forever(self::OFFSET_KEY, $update['update_id'] + 1);

                if ($this->linkFromMessage((array) ($update['message'] ?? []), $token)) {
                    $linked++;
                }
            }
        });

        return $linked;
    }

    /**
     * Forget the person's Telegram chat.
     */
    public function unlink(User $user): void
    {
        $user->forceFill(['telegram_chat_id' => null])->save();
    }

    /**
     * @param  array<string, mixed>  $message
     */
    private function linkFromMessage(array $message, string $token): bool
    {
        $chatId = $message['chat']['id'] ?? null;

        if (($message['chat']['type'] ?? null) !== 'private' || $chatId === null) {
            return false;
        }

        if (! preg_match('/^\/start\s+([A-Z0-9]{10})\b/i', (string) ($message['text'] ?? ''), $matches)) {
            return false;
        }

        $key = 'telegram-link:'.Str::upper($matches[1]);
        $user = User::query()->find(Cache::pull($key));

        if ($user === null) {
            $this->reply($token, $chatId, 'That code has expired. Open AXIS and press Connect Telegram again.');

            return false;
        }

        $user->forceFill(['telegram_chat_id' => (string) $chatId])->save();
        $this->reply($token, $chatId, 'Connected. AXIS will message you here, '.$user->name.'.');

        return true;
    }

    private function reply(string $token, int|string $chatId, string $text): void
    {
        try {
            TelegramBot::client($token)->post('sendMessage', ['chat_id' => $chatId, 'text' => $text]);
        } catch (ConnectionException) {
            // The link is already saved; the confirmation message is a courtesy.
        }
    }
}
