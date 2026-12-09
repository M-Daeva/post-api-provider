<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

/**
 * Dev mail transport that delivers messages through the Resend HTTP API and
 * mirrors a copy into the local Mailpit instance (its preview UI keeps
 * working). The dev network blocks SMTP egress, so the API is the only path
 * that reaches real inboxes from here.
 */
class ResendApiTransport extends AbstractTransport
{
    /**
     * Create a new Resend API transport instance.
     */
    public function __construct(
        private readonly string $apiKey,
        private readonly string $apiUrl,
        private readonly string $mailpitUrl,
    ) {
        parent::__construct();
    }

    /**
     * Get the string representation of the transport.
     */
    public function __toString(): string
    {
        return 'resend-api://default';
    }

    /**
     * Mirror the message to Mailpit and send it through the Resend API.
     */
    protected function doSend(SentMessage $message): void
    {
        $email = $message->getOriginalMessage();

        if (! $email instanceof Email) {
            throw new TransportException(sprintf(
                'The "%s" transport only supports Symfony Email messages, %s given.',
                (string) $this,
                get_debug_type($email),
            ));
        }

        try {
            $this->mirrorToMailpit($email);

            if ($this->apiKey === '') {
                return;
            }

            $response = Http::withHeaders([
                'Authorization' => 'Bearer '.$this->apiKey,
                'Idempotency-Key' => $message->getMessageId(),
            ])->acceptJson()
                ->post(rtrim($this->apiUrl, '/').'/emails', $this->resendPayload($email));
        } catch (ConnectionException $e) {
            throw new TransportException(sprintf(
                'The "%s" transport could not connect to an HTTP endpoint: %s',
                (string) $this,
                $e->getMessage(),
            ), 0, $e);
        }

        if ($response->failed()) {
            throw new TransportException(
                'Resend API request failed ('.$response->status().'): '.$response->body(),
            );
        }
    }

    /**
     * Store a copy of the message in the local Mailpit instance.
     *
     * The mirror is a dev convenience only — when Mailpit is unreachable
     * (e.g. on production, where this transport can still be used for the
     * Resend API part) the send continues and a warning is logged instead of
     * failing the whole message.
     */
    private function mirrorToMailpit(Email $email): void
    {
        try {
            $response = Http::acceptJson()
                ->post(rtrim($this->mailpitUrl, '/').'/api/v1/send', $this->mailpitPayload($email));
        } catch (ConnectionException $e) {
            Log::warning('Mailpit mirror unavailable — skipping the local preview copy', [
                'error' => $e->getMessage(),
            ]);

            return;
        }

        if ($response->failed()) {
            Log::warning('Mailpit mirror request failed — skipping the local preview copy', [
                'status' => $response->status(),
            ]);
        }
    }

    /**
     * Build the Resend "send email" API payload.
     *
     * @return array<string, mixed>
     */
    private function resendPayload(Email $email): array
    {
        $from = $email->getFrom()[0] ?? null;
        $to = $email->getTo();

        if ($from === null || $to === []) {
            throw new TransportException('The Resend API transport requires a from and at least one to address.');
        }

        $payload = [
            'from' => $from->toString(),
            'to' => $this->toStrings($to),
            'subject' => $email->getSubject() ?? '',
        ];

        if ($cc = $this->toStrings($email->getCc())) {
            $payload['cc'] = $cc;
        }

        if ($bcc = $this->toStrings($email->getBcc())) {
            $payload['bcc'] = $bcc;
        }

        if ($replyTo = $this->toStrings($email->getReplyTo())) {
            $payload['reply_to'] = count($replyTo) === 1 ? $replyTo[0] : $replyTo;
        }

        if ($text = $email->getTextBody()) {
            $payload['text'] = $text;
        }

        if ($html = $email->getHtmlBody()) {
            $payload['html'] = $html;
        }

        if ($attachments = $this->attachments($email)) {
            $payload['attachments'] = $attachments;
        }

        return $payload;
    }

    /**
     * Build the Mailpit "send message" API payload.
     *
     * @return array<string, mixed>
     */
    private function mailpitPayload(Email $email): array
    {
        $from = $email->getFrom()[0] ?? null;
        $to = $email->getTo();

        if ($from === null || $to === []) {
            throw new TransportException('The Mailpit mirror requires a from and at least one to address.');
        }

        $payload = [
            'From' => $this->toMailpitAddress($from),
            'To' => array_map($this->toMailpitAddress(...), $to),
            'Subject' => $email->getSubject() ?? '',
        ];

        if ($cc = $email->getCc()) {
            $payload['Cc'] = array_map($this->toMailpitAddress(...), $cc);
        }

        if ($bcc = $email->getBcc()) {
            $payload['Bcc'] = array_map(fn (Address $address) => $address->getAddress(), $bcc);
        }

        if ($replyTo = $email->getReplyTo()) {
            $payload['ReplyTo'] = array_map($this->toMailpitAddress(...), $replyTo);
        }

        if ($text = $email->getTextBody()) {
            $payload['Text'] = $text;
        }

        if ($html = $email->getHtmlBody()) {
            $payload['HTML'] = $html;
        }

        return $payload;
    }

    /**
     * Map addresses to Resend's "Name <email>" string format.
     *
     * @param  list<Address>  $addresses
     * @return list<string>
     */
    private function toStrings(array $addresses): array
    {
        return array_map(fn (Address $address) => $address->toString(), $addresses);
    }

    /**
     * Map an address to Mailpit's SendAddress object.
     *
     * @return array{Email: string, Name?: string}
     */
    private function toMailpitAddress(Address $address): array
    {
        $mailpitAddress = ['Email' => $address->getAddress()];

        if ($address->getName() !== null) {
            $mailpitAddress['Name'] = $address->getName();
        }

        return $mailpitAddress;
    }

    /**
     * Map attachments to Resend's base64 attachment format.
     *
     * @return list<array{content: string, filename: string}>
     */
    private function attachments(Email $email): array
    {
        return array_map(
            fn ($attachment) => [
                'content' => base64_encode($attachment->getBody()),
                'filename' => $attachment->getFilename(),
            ],
            $email->getAttachments(),
        );
    }
}
