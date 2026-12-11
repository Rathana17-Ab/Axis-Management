<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\TelegramLinker;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Notifications\DatabaseNotification;

class NotificationController extends Controller
{
    /**
     * The signed-in person's latest notifications and how many are unread.
     */
    public function index(): JsonResponse
    {
        $user = $this->member();

        return response()->json([
            'unread' => $user->unreadNotifications()->count(),
            'data' => $user->notifications()->limit(30)->get()->map(fn (DatabaseNotification $n): array => [
                'id' => $n->id,
                ...$n->data,
                'read' => $n->read_at !== null,
                'created_at' => $n->created_at?->toIso8601String(),
            ])->values(),
        ]);
    }

    public function read(string $notification): Response
    {
        $this->member()->notifications()->whereKey($notification)->firstOrFail()->markAsRead();

        return response()->noContent();
    }

    public function readAll(): Response
    {
        $this->member()->unreadNotifications()->update(['read_at' => now()]);

        return response()->noContent();
    }

    /**
     * Start linking Telegram: the person sends "/start CODE" to the bot.
     */
    public function telegramStatus(TelegramLinker $linker): JsonResponse
    {
        return response()->json(['linked' => filled($this->member()->telegram_chat_id)]);
    }

    public function telegramCode(TelegramLinker $linker): JsonResponse
    {
        $code = $linker->createCode($this->member());
        $bot = $linker->botUsername();

        return response()->json([
            'code' => $code,
            'url' => $bot ? 'https://t.me/'.$bot.'?start='.$code : null,
        ]);
    }

    /**
     * Check for the /start message right now instead of waiting for the scheduler.
     */
    public function telegramCheck(TelegramLinker $linker): JsonResponse
    {
        $linker->syncPending();

        return response()->json(['linked' => filled($this->member()->fresh()->telegram_chat_id)]);
    }

    public function telegramUnlink(TelegramLinker $linker): Response
    {
        $linker->unlink($this->member());

        return response()->noContent();
    }

    private function member(): User
    {
        return $this->actingMember() ?? abort(403);
    }
}
