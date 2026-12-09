<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class DeletionWarningNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * Get the notification's delivery channels.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        $channels = ['mail'];

        if ($notifiable instanceof User
            && $notifiable->whatsappPhoneChatId() !== null
            && config('services.whatsapp.enabled')) {
            $channels[] = WhatsAppChannel::class;
        }

        return $channels;
    }

    /**
     * Get the mail representation of the notification.
     */
    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Your account will be deleted in 1 hour')
            ->line('Your account has not made any API requests in the last 23 hours.')
            ->line('Inactive accounts are automatically deleted after 24 hours without API usage.')
            ->line('To keep your account, make any request to the API with your key in the next hour.')
            ->action('View documentation', route('docs'))
            ->line('If you no longer need the account, you can ignore this email — everything will be removed automatically.');
    }

    /**
     * Get the WhatsApp representation of the notification.
     */
    public function toWhatsApp(object $notifiable): WhatsAppMessage
    {
        return (new WhatsAppMessage)
            ->line('Heads up: your account will be deleted in 1 hour because no API requests were made in the last 23 hours.')
            ->line('Make any request to the API with your key in the next hour to keep your account.');
    }
}
