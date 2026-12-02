<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

class TelegramCheck extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'telegram:check {--send : Post a test message to the configured Daily Plan group}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Check the Daily Plan Telegram bot, list the chats it can see (to find the group id), and optionally send a test message';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $token = (string) config('services.telegram.bot_token');

        if ($token === '') {
            $this->error('TELEGRAM_BOT_TOKEN is not set in .env. Create a bot with @BotFather in Telegram and paste its token there.');

            return self::FAILURE;
        }

        try {
            $me = $this->telegram($token)->get('getMe');

            if (! $me->successful()) {
                $this->error('Telegram rejected the bot token ('.$this->reason($me).'). Check TELEGRAM_BOT_TOKEN, then run php artisan config:clear.');

                return self::FAILURE;
            }

            $this->info('Bot found: @'.$me->json('result.username').' ('.$me->json('result.first_name').')');

            $this->listChats($token);

            return $this->option('send') ? $this->sendTest($token) : self::SUCCESS;
        } catch (ConnectionException) {
            $this->error('Could not reach Telegram. Check this server\'s internet connection and try again.');

            return self::FAILURE;
        }
    }

    /**
     * Show the chats that recently talked to the bot, so the group's id can be copied.
     */
    private function listChats(string $token): void
    {
        $updates = $this->telegram($token)->get('getUpdates', ['limit' => 100]);

        if (! $updates->successful()) {
            $this->warn('Could not read recent chats ('.$this->reason($updates).').');

            return;
        }

        $chats = collect($updates->json('result', []))
            ->map(fn (array $update): ?array => $update['message']['chat']
                ?? $update['my_chat_member']['chat']
                ?? $update['channel_post']['chat']
                ?? null)
            ->filter()
            ->unique('id')
            ->map(fn (array $chat): array => [
                $chat['id'],
                $chat['type'],
                $chat['title'] ?? trim(($chat['first_name'] ?? '').' '.($chat['last_name'] ?? '')),
            ])
            ->values();

        if ($chats->isEmpty()) {
            $this->warn('The bot has not seen any chat yet. Add it to your team group, send any message there, then run this command again.');

            return;
        }

        $this->table(['Chat id', 'Type', 'Name'], $chats->all());
        $this->line('Copy the id of your team group (it starts with -100) into TELEGRAM_DAILY_PLAN_CHAT_ID in .env.');
    }

    /**
     * Post a short test message to the configured group.
     */
    private function sendTest(string $token): int
    {
        $chatId = (string) config('services.telegram.daily_plan_chat_id');

        if ($chatId === '') {
            $this->error('TELEGRAM_DAILY_PLAN_CHAT_ID is not set in .env, so there is nowhere to send the test message.');

            return self::FAILURE;
        }

        $response = $this->telegram($token)->post('sendMessage', [
            'chat_id' => $chatId,
            'text' => '✅ AXIS Daily Plan is connected to this group.',
        ]);

        if (! $response->successful()) {
            $this->error('The test message was not sent ('.$this->reason($response).').');

            return self::FAILURE;
        }

        $this->info('Test message sent. Check your Telegram group.');

        return self::SUCCESS;
    }

    /**
     * The Bot API client. The token is part of the URL, so it is never printed.
     */
    private function telegram(string $token): PendingRequest
    {
        return Http::baseUrl('https://api.telegram.org/bot'.$token.'/')
            ->acceptJson()
            ->connectTimeout(5)
            ->timeout(15);
    }

    /**
     * Telegram's own explanation of a failure.
     */
    private function reason(Response $response): string
    {
        return (string) ($response->json('description') ?? 'HTTP '.$response->status());
    }
}
