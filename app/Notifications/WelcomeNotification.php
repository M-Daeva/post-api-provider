<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class WelcomeNotification extends Notification implements ShouldQueue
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
            ->subject('Welcome to the Posts API!')
            ->line('Your account has been created successfully.')
            ->line('Create your API key from the dashboard and start making requests to the posts API right away.')
            ->action('Go to dashboard', route('dashboard'))
            ->line('Thank you for joining us!');
    }

    /**
     * Get the WhatsApp representation of the notification.
     */
    public function toWhatsApp(object $notifiable): WhatsAppMessage
    {
        return (new WhatsAppMessage)
            ->line('Welcome to the Posts API! Your account has been created successfully.')
            ->line('Create your API key from the dashboard and start making requests to the posts API right away.')
            ->line(route('dashboard'));
    }
}
