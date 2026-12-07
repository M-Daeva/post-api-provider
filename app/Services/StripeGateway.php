<?php

namespace App\Services;

use App\Models\Payment;
use Stripe\Event;
use Stripe\Exception\SignatureVerificationException;
use Stripe\StripeClient;
use Stripe\Webhook;

class StripeGateway
{
    private ?StripeClient $client = null;

    public function isConfigured(): bool
    {
        return filled(config('services.stripe.secret')) && filled(config('services.stripe.key'));
    }

    /**
     * Create a Stripe Checkout session for a one-time card payment and
     * return the hosted checkout URL.
     */
    public function createCheckoutSession(Payment $payment, string $successUrl, string $cancelUrl): string
    {
        $session = $this->client()->checkout->sessions->create([
            'mode' => 'payment',
            'client_reference_id' => (string) $payment->id,
            'line_items' => [[
                'price_data' => [
                    'currency' => strtolower($payment->currency),
                    'unit_amount' => (int) round((float) $payment->amount * 100),
                    'product_data' => [
                        'name' => "Posts API — {$payment->plan->label()} plan",
                    ],
                ],
                'quantity' => 1,
            ]],
            'success_url' => $successUrl,
            'cancel_url' => $cancelUrl,
        ]);

        return $session->url;
    }

    /**
     * Fetch a checkout session and return the fields the application needs.
     *
     * @return array{id: string, payment_status: string, status: string}
     */
    public function retrieveSession(string $sessionId): array
    {
        $session = $this->client()->checkout->sessions->retrieve($sessionId);

        return [
            'id' => $session->id,
            'payment_status' => $session->payment_status,
            'status' => $session->status,
        ];
    }

    /**
     * Build a verified event from a webhook payload.
     *
     * @throws SignatureVerificationException
     * @throws \UnexpectedValueException
     */
    public function constructEvent(string $payload, string $signature): Event
    {
        return Webhook::constructEvent($payload, $signature, config('services.stripe.webhook_secret'));
    }

    private function client(): StripeClient
    {
        return $this->client ??= new StripeClient(config('services.stripe.secret'));
    }
}
