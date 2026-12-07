<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\URL;
use Symfony\Component\Mime\Email;

class UserInvitationNotification extends Notification
{
    /** Hours the invitation link stays valid. */
    public const EXPIRES_IN_HOURS = 48;

    /**
     * Get the notification's delivery channels.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    /**
     * Build the invitation email. The signed link carries only the user id, never the email address.
     */
    public function toMail(User $notifiable): MailMessage
    {
        $url = URL::temporarySignedRoute(
            'invitation.accept',
            now()->addHours(self::EXPIRES_IN_HOURS),
            ['user' => $notifiable->id],
        );

        return (new MailMessage)
            ->subject('You have been invited to Axis Management')
            // The mail header shows cid:axis-logo, so the logo is embedded in the email itself (same as the reset-code email).
            ->withSymfonyMessage(fn (Email $message) => $message->embedFromPath(public_path('images/brand/axis-symbol-white.png'), 'axis-logo', 'image/png'))
            ->greeting("Hello {$notifiable->name},")
            ->line('You have been invited to join Axis Management. Choose a password to activate your account.')
            ->action('Set up your account', $url)
            ->line('This link expires in '.self::EXPIRES_IN_HOURS.' hours and can only be used once.')
            ->line('If you were not expecting this invitation, you can ignore this email.');
    }
}
