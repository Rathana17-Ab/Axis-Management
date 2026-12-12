<?php

namespace App\Notifications;

use App\Notifications\Channels\TelegramChannel;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use Illuminate\Queue\SerializesModels;

/**
 * Base of every AXIS notification: one short title and body, shown in the bell and sent to the person's Telegram.
 * Subclasses only say what happened and where it leads.
 */
abstract class AxisNotification extends Notification implements ShouldQueue
{
    use Queueable, SerializesModels;

    /**
     * Never retry: a retry would repeat the channels that already worked and duplicate the notification.
     */
    public int $tries = 1;

    /**
     * What happened, for the bell and Telegram.
     *
     * @return array{kind: string, title: string, body: string, page: string, module_id?: int|null, task_id?: int|null}
     */
    abstract public function summary(): array;

    /**
     * The channels this person can be reached on: the bell always, Telegram once linked.
     * The bell comes first.
     *
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        $channels = ['database'];

        if (filled($notifiable->telegram_chat_id ?? null)) {
            $channels[] = TelegramChannel::class;
        }

        return $channels;
    }

    /**
     * The stored notification, read by the bell.
     *
     * @return array{kind: string, title: string, body: string, page: string, module_id?: int|null, task_id?: int|null}
     */
    public function toArray(object $notifiable): array
    {
        return $this->summary();
    }

    /**
     * The Telegram text (HTML mode): a bold title and the body.
     */
    public function toTelegram(object $notifiable): string
    {
        $summary = $this->summary();

        return '<b>'.e($summary['title']).'</b>'."\n".e($summary['body']);
    }
}
