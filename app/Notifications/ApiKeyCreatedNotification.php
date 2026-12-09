<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ApiKeyCreatedNotification extends Notification implements ShouldQueue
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
            ->subject('Your API key has been created')
            ->line('Your private API key has been created and your personal posts list (30 posts) is ready to use.')
            ->line('Keep your key secret — treat it like a password. Anyone with the key can access your posts API.')
            ->action('View dashboard', route('dashboard'))
            ->line('If this was not you, please contact support.');
    }

    /**
     * Get the WhatsApp representation of the notification.
     */
    public function toWhatsApp(object $notifiable): WhatsAppMessage
    {
        return (new WhatsAppMessage)
            ->line('Your API key has been created and your personal posts list (30 posts) is ready to use.')
            ->line('Keep your key secret — treat it like a password.')
            ->line(route('dashboard'));
    }
}
