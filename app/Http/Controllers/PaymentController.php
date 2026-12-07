<?php

namespace App\Http\Controllers;

use App\Enums\PaymentMethod;
use App\Enums\PaymentProvider;
use App\Enums\PaymentStatus;
use App\Enums\Plan;
use App\Models\Payment;
use App\Services\NowPaymentsGateway;
use App\Services\PaymentService;
use App\Services\StripeGateway;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

class PaymentController extends Controller
{
    public function __construct(
        private PaymentService $payments,
    ) {
        //
    }

    /**
     * Show the crypto checkout page where the network is chosen.
     */
    public function createCrypto(string $plan): View
    {
        $plan = $this->resolvePlan($plan);

        return view('checkout-crypto', [
            'plan' => $plan,
            'payCurrencies' => config('services.nowpayments.pay_currencies'),
        ]);
    }

    /**
     * Create a Stripe Checkout session and redirect to it.
     */
    public function payByCard(Request $request, string $plan): RedirectResponse
    {
        $plan = $this->resolvePlan($plan);
        $gateway = app(StripeGateway::class);

        if (! $gateway->isConfigured()) {
            return back()->withErrors([
                'payment' => 'Card payments are not configured (STRIPE_KEY / STRIPE_SECRET are missing).',
            ]);
        }

        $payment = $request->user()->payments()->create([
            'provider' => PaymentProvider::Stripe,
            'method' => PaymentMethod::Card,
            'plan' => $plan,
            'amount' => $plan->price(),
            'currency' => 'USD',
            'status' => PaymentStatus::Pending,
        ]);

        $checkoutUrl = $gateway->createCheckoutSession(
            $payment,
            route('payments.stripe.return', $payment).'?session_id={CHECKOUT_SESSION_ID}',
            route('pricing'),
        );

        return redirect($checkoutUrl);
    }

    /**
     * Create a NOWPayments invoice and show the payment page.
     */
    public function payByCrypto(Request $request, string $plan): RedirectResponse
    {
        $plan = $this->resolvePlan($plan);
        $gateway = app(NowPaymentsGateway::class);

        $validated = $request->validate([
            'pay_currency' => ['required', Rule::in(array_keys(config('services.nowpayments.pay_currencies')))],
        ]);

        if (! $gateway->isConfigured()) {
            return back()->withErrors([
                'payment' => 'Crypto payments are not configured (NOWPAYMENTS_API_KEY is missing).',
            ]);
        }

        $payment = $request->user()->payments()->create([
            'provider' => PaymentProvider::NowPayments,
            'method' => PaymentMethod::Crypto,
            'plan' => $plan,
            'amount' => $plan->price(),
            'currency' => 'USD',
            'status' => PaymentStatus::Pending,
        ]);

        try {
            $invoice = $gateway->createInvoice($payment, $validated['pay_currency']);
        } catch (RuntimeException $e) {
            $payment->update(['status' => PaymentStatus::Failed]);

            return back()->withErrors(['payment' => $e->getMessage()]);
        }

        $payment->update([
            'provider_ref' => $invoice['id'] ?? null,
            'provider_data' => [
                'payment_id' => $invoice['payment_id'] ?? null,
                'pay_address' => $invoice['pay_address'] ?? null,
                'pay_amount' => $invoice['pay_amount'] ?? null,
                'pay_currency' => $invoice['pay_currency'] ?? null,
            ],
        ]);

        return redirect()->route('payments.show', $payment);
    }

    /**
     * Show the payment details page.
     */
    public function show(Payment $payment): View
    {
        $this->authorizePayment($payment);

        $payCurrency = $payment->provider_data['pay_currency'] ?? null;

        return view('payment', [
            'payment' => $payment,
            'payCurrencyLabel' => $payCurrency !== null
                ? (config('services.nowpayments.pay_currencies.'.$payCurrency) ?? $payCurrency)
                : null,
        ]);
    }

    /**
     * Poll the payment status (refreshes from the provider when pending).
     */
    public function status(Payment $payment): JsonResponse
    {
        $this->authorizePayment($payment);

        if ($payment->status === PaymentStatus::Pending) {
            $this->refreshFromProvider($payment);
        }

        return response()->json([
            'status' => $payment->status->value,
            'paid' => $payment->status === PaymentStatus::Paid,
        ]);
    }

    /**
     * Handle the return from Stripe Checkout.
     */
    public function stripeReturn(Request $request, Payment $payment): RedirectResponse
    {
        $this->authorizePayment($payment);

        $gateway = app(StripeGateway::class);

        if (! $gateway->isConfigured()) {
            return redirect()->route('pricing');
        }

        try {
            $session = $gateway->retrieveSession($request->string('session_id'));
        } catch (Throwable) {
            return redirect()->route('payments.show', $payment);
        }

        $payment->update(['provider_ref' => $session['id']]);

        if ($session['payment_status'] === 'paid' && $payment->status === PaymentStatus::Pending) {
            $this->payments->markPaid($payment);

            return redirect()->route('dashboard')
                ->with('status', 'Payment successful — your paid plan is now active!');
        }

        return redirect()->route('payments.show', $payment)
            ->with('status', 'Your payment has not been completed yet.');
    }

    /**
     * Refresh a pending payment from its provider and apply the result.
     */
    private function refreshFromProvider(Payment $payment): void
    {
        try {
            $status = match ($payment->provider) {
                PaymentProvider::Stripe => $this->refreshStripePayment($payment),
                PaymentProvider::NowPayments => $this->refreshCryptoPayment($payment),
            };

            match ($status) {
                'paid' => $this->payments->markPaid($payment),
                'failed' => $this->payments->markUnpaid($payment, PaymentStatus::Failed),
                'expired' => $this->payments->markUnpaid($payment, PaymentStatus::Expired),
                default => null,
            };
        } catch (Throwable) {
            // Keep the current status; the next poll will retry.
        }
    }

    private function refreshStripePayment(Payment $payment): string
    {
        $session = app(StripeGateway::class)->retrieveSession((string) $payment->provider_ref);

        return match ($session['payment_status']) {
            'paid' => 'paid',
            'unpaid' => $session['status'] === 'expired' ? 'expired' : 'pending',
            default => 'pending',
        };
    }

    private function refreshCryptoPayment(Payment $payment): string
    {
        $paymentId = $payment->provider_data['payment_id'] ?? null;

        if ($paymentId === null) {
            return 'pending';
        }

        $response = app(NowPaymentsGateway::class)->getPayment((string) $paymentId);

        return match ($response['payment_status'] ?? null) {
            'finished' => 'paid',
            'failed', 'refunded' => 'failed',
            'expired' => 'expired',
            default => 'pending',
        };
    }

    private function authorizePayment(Payment $payment): void
    {
        abort_unless($payment->user_id === auth()->id(), 404);
    }

    private function resolvePlan(string $plan): Plan
    {
        $resolved = Plan::tryFrom($plan);

        throw_unless($resolved instanceof Plan, new NotFoundHttpException);

        return $resolved;
    }
}
