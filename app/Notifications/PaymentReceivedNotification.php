<?php

namespace App\Notifications;

use App\Models\AccessGrant;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PaymentReceivedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * Create a new notification instance.
     */
    public function __construct(public AccessGrant $grant)
    {
        //
    }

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
            ->subject('Payment received — paid plan activated')
            ->line("Thank you for your payment! Your {$this->grant->plan->label()} paid plan is now active.")
            ->line('Your API rate limit has been raised to 20 requests per minute.')
            ->line('Plan expires: '.$this->grant->expires_at->format('Y-m-d H:i T'))
            ->action('View dashboard', route('dashboard'))
            ->line('Thank you for supporting us!');
    }

    /**
     * Get the WhatsApp representation of the notification.
     */
    public function toWhatsApp(object $notifiable): WhatsAppMessage
    {
        return (new WhatsAppMessage)
            ->line("Payment received! Your {$this->grant->plan->label()} paid plan is now active (20 requests/min).")
            ->line('Plan expires: '.$this->grant->expires_at->format('Y-m-d H:i T'));
    }
}
