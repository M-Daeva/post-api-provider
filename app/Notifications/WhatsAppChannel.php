<?php

namespace App\Notifications;

use App\Services\GreenApiGateway;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Log;

/**
 * Custom notification channel that delivers WhatsApp messages through the
 * Green API gateway (an unofficial WhatsApp Web bridge linked to the store
 * owner's phone). The channel is only added by a notification's via() method
 * when WhatsApp delivery is enabled and the notifiable has a phone number,
 * but send() guards again for direct invocations.
 */
class WhatsAppChannel
{
    /**
     * Create a new WhatsApp channel instance.
     */
    public function __construct(private readonly GreenApiGateway $gateway)
    {
        //
    }

    /**
     * Send the given notification.
     */
    public function send(object $notifiable, Notification $notification): void
    {
        if (! config('services.whatsapp.enabled')) {
            return;
        }

        $message = $notification->toWhatsApp($notifiable);

        if (! $message instanceof WhatsAppMessage || $message->content() === '') {
            return;
        }

        $chatId = $notifiable->routeNotificationFor('whatsapp', $notification);

        if (! is_string($chatId) || $chatId === '') {
            return;
        }

        $this->gateway->sendMessage($chatId, $message->content());

        Log::channel('whatsapp')->info('WhatsApp message sent', [
            'chat_id' => $chatId,
            'content' => $message->content(),
        ]);
    }
}
