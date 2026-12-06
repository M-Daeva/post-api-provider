<?php

namespace App\Http\Controllers\Webhook;

use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Services\PaymentService;
use App\Services\StripeGateway;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Stripe\Exception\SignatureVerificationException;
use UnexpectedValueException;

class StripeWebhookController extends Controller
{
    public function __construct(private PaymentService $payments)
    {
        //
    }

    /**
     * Handle a Stripe webhook event.
     */
    public function __invoke(Request $request): JsonResponse
    {
        $gateway = app(StripeGateway::class);

        if (! $gateway->isConfigured()) {
            return response()->json(['message' => 'Not configured'], 503);
        }

        try {
            $event = $gateway->constructEvent(
                $request->getContent(),
                $request->header('Stripe-Signature', ''),
            );
        } catch (UnexpectedValueException|SignatureVerificationException) {
            return response()->json(['message' => 'Invalid signature'], 401);
        }

        $session = $event->data->object;
        $payment = Payment::find($session->client_reference_id ?? null);

        if ($payment === null) {
            return response()->json(['message' => 'Payment not found'], 404);
        }

        $payment->update(['provider_ref' => $session->id]);

        match ($event->type) {
            'checkout.session.completed' => $this->payments->markPaid($payment),
            'checkout.session.expired' => $this->payments->markUnpaid($payment, PaymentStatus::Expired),
            default => null,
        };

        return response()->json(['received' => true]);
    }
}
