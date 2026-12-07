<?php

namespace App\Http\Controllers\Webhook;

use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Services\NowPaymentsGateway;
use App\Services\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NowPaymentsWebhookController extends Controller
{
    public function __construct(private PaymentService $payments)
    {
        //
    }

    /**
     * Handle a NOWPayments IPN webhook.
     */
    public function __invoke(Request $request): JsonResponse
    {
        $gateway = app(NowPaymentsGateway::class);

        if (! $gateway->isConfigured()) {
            return response()->json(['message' => 'Not configured'], 503);
        }

        $payload = $request->all();
        $signature = $request->header('x-nowpayments-sig', '');

        if (! $gateway->verifySignature($payload, $signature)) {
            return response()->json(['message' => 'Invalid signature'], 401);
        }

        $payment = Payment::find($payload['order_id'] ?? null);

        if ($payment === null) {
            return response()->json(['message' => 'Payment not found'], 404);
        }

        $payment->update([
            'provider_data' => array_merge($payment->provider_data ?? [], [
                'payment_id' => $payload['payment_id'] ?? $payment->provider_data['payment_id'] ?? null,
            ]),
        ]);

        match ($payload['payment_status'] ?? null) {
            'finished' => $this->payments->markPaid($payment),
            'failed', 'refunded' => $this->payments->markUnpaid($payment, PaymentStatus::Failed),
            'expired' => $this->payments->markUnpaid($payment, PaymentStatus::Expired),
            default => null,
        };

        return response()->json(['received' => true]);
    }
}
