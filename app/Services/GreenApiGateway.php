<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/**
 * Gateway for Green API (https://green-api.com), an unofficial WhatsApp Web
 * bridge: a Green API "instance" is linked to a real WhatsApp account by
 * scanning a QR code, and messages are then sent from that account over the
 * REST API. The dev network blocks Meta's official endpoints and SMTP-style
 * egress, while api.green-api.com is reachable — mirroring the role the
 * Resend API transport plays for email.
 */
class GreenApiGateway
{
    /**
     * Create a new Green API gateway instance.
     */
    public function __construct(
        private readonly string $apiUrl,
        private readonly string $idInstance,
        private readonly string $apiToken,
    ) {
        //
    }

    /**
     * Send a text message to a WhatsApp chat (e.g. "5215512345678@c.us").
     *
     * @throws RuntimeException when the request cannot be delivered
     */
    public function sendMessage(string $chatId, string $text): void
    {
        $url = sprintf(
            '%s/waInstance%s/sendMessage/%s',
            rtrim($this->apiUrl, '/'),
            $this->idInstance,
            $this->apiToken,
        );

        try {
            Http::timeout(10)
                ->retry(2, 250, function (Throwable $exception) {
                    return $exception instanceof ConnectionException
                        || ($exception instanceof RequestException && $exception->response->serverError());
                })
                ->acceptJson()
                ->post($url, [
                    'chatId' => $chatId,
                    'message' => $text,
                ])
                ->throw();
        } catch (Throwable $e) {
            throw new RuntimeException('Green API request failed: '.$e->getMessage(), 0, $e);
        }
    }
}
