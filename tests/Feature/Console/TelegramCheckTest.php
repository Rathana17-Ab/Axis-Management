<?php

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    Http::preventStrayRequests();
    config(['services.telegram.bot_token' => '123:secret-token', 'services.telegram.daily_plan_chat_id' => '-1001234567890']);
});

it('asks for a bot token when none is set', function () {
    config(['services.telegram.bot_token' => null]);

    $this->artisan('telegram:check')
        ->expectsOutputToContain('TELEGRAM_BOT_TOKEN is not set')
        ->assertFailed();
});

it('reports a rejected token without printing it', function () {
    Http::fake(['*/getMe' => Http::response(['ok' => false, 'description' => 'Unauthorized'], 401)]);

    $this->artisan('telegram:check')
        ->expectsOutputToContain('Telegram rejected the bot token (Unauthorized)')
        ->doesntExpectOutputToContain('secret-token')
        ->assertFailed();
});

it('lists the chats the bot can see so the group id can be copied', function () {
    Http::fake([
        '*/getMe' => Http::response(['ok' => true, 'result' => ['username' => 'axis_plan_bot', 'first_name' => 'Axis Plan']]),
        '*/getUpdates*' => Http::response(['ok' => true, 'result' => [
            ['message' => ['chat' => ['id' => -1009876543210, 'type' => 'supergroup', 'title' => 'Dev Team']]],
            ['my_chat_member' => ['chat' => ['id' => -1009876543210, 'type' => 'supergroup', 'title' => 'Dev Team']]],
            ['message' => ['chat' => ['id' => 42, 'type' => 'private', 'first_name' => 'Dara']]],
        ]]),
    ]);

    $this->artisan('telegram:check')
        ->expectsOutputToContain('Bot found: @axis_plan_bot')
        ->expectsTable(['Chat id', 'Type', 'Name'], [[-1009876543210, 'supergroup', 'Dev Team'], [42, 'private', 'Dara']])
        ->assertSuccessful();
});

it('tells you to add the bot to the group when it has seen no chats', function () {
    Http::fake([
        '*/getMe' => Http::response(['ok' => true, 'result' => ['username' => 'axis_plan_bot', 'first_name' => 'Axis Plan']]),
        '*/getUpdates*' => Http::response(['ok' => true, 'result' => []]),
    ]);

    $this->artisan('telegram:check')
        ->expectsOutputToContain('has not seen any chat yet')
        ->assertSuccessful();
});

it('sends a test message to the configured group', function () {
    Http::fake([
        '*/getMe' => Http::response(['ok' => true, 'result' => ['username' => 'axis_plan_bot', 'first_name' => 'Axis Plan']]),
        '*/getUpdates*' => Http::response(['ok' => true, 'result' => []]),
        '*/sendMessage' => Http::response(['ok' => true, 'result' => ['message_id' => 7]]),
    ]);

    $this->artisan('telegram:check --send')
        ->expectsOutputToContain('Test message sent')
        ->assertSuccessful();

    Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/sendMessage') && $request['chat_id'] === '-1001234567890');
});

it('explains why a test message could not be sent', function () {
    Http::fake([
        '*/getMe' => Http::response(['ok' => true, 'result' => ['username' => 'axis_plan_bot', 'first_name' => 'Axis Plan']]),
        '*/getUpdates*' => Http::response(['ok' => true, 'result' => []]),
        '*/sendMessage' => Http::response(['ok' => false, 'description' => 'Bad Request: chat not found'], 400),
    ]);

    $this->artisan('telegram:check --send')
        ->expectsOutputToContain('Bad Request: chat not found')
        ->assertFailed();
});
