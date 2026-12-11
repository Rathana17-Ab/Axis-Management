<?php

namespace App\Support;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/**
 * The one place that builds the Telegram Bot API client, so every caller gets the same base URL and timeouts.
 */
class TelegramBot
{
    /**
     * Seconds allowed to open the connection.
     */
    private const CONNECT_TIMEOUT = 5;

    /**
     * Seconds allowed for the whole request.
     */
    private const TIMEOUT = 15;

    /**
     * A Bot API client for the given token. The token is part of the URL, so it must never be written to messages or logs.
     */
    public static function client(string $token): PendingRequest
    {
        return Http::baseUrl('https://api.telegram.org/bot'.$token.'/')
            ->acceptJson()
            ->asJson()
            ->connectTimeout(self::CONNECT_TIMEOUT)
            ->timeout(self::TIMEOUT);
    }
}
