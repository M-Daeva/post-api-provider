<?php

namespace App\Services;

use App\Models\Payment;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class NowPaymentsGateway
{
    public function isConfigured(): bool
    {
        return filled(config('services.nowpayments.api_key'));
    }

    /**
     * Create a NOWPayments invoice for a payment.
     *
     * @return array<string, mixed>
     */
    public function createInvoice(Payment $payment, string $payCurrency): array
    {
        $response = $this->request('post', '/v1/invoice', [
            'price_amount' => (float) $payment->amount,
            'price_currency' => strtolower($payment->currency),
            'pay_currency' => $payCurrency,
            'order_id' => (string) $payment->id,
            'order_description' => "Posts API — {$payment->plan->label()} plan",
            'ipn_callback_url' => route('webhooks.nowpayments'),
        ]);

        if ($response->failed()) {
            throw new RuntimeException('NOWPayments invoice creation failed: '.$response->body());
        }

        return $response->json();
    }

    /**
     * Fetch the current payment status from NOWPayments.
     *
     * @return array<string, mixed>
     */
    public function getPayment(string $paymentId): array
    {
        $response = $this->request('get', "/v1/payment/{$paymentId}");

        if ($response->failed()) {
            throw new RuntimeException('NOWPayments payment lookup failed: '.$response->body());
        }

        return $response->json();
    }

    /**
     * Verify an IPN webhook signature. The signature is an HMAC-SHA512 of
     * the sorted JSON payload, sent in the "x-nowpayments-sig" header.
     *
     * @param  array<string, mixed>  $payload
     */
    public function verifySignature(array $payload, string $signature): bool
    {
        $secret = config('services.nowpayments.ipn_secret');

        if (! is_string($secret) || $secret === '' || $signature === '') {
            return false;
        }

        $sortedJson = json_encode($this->sortRecursively($payload), JSON_UNESCAPED_SLASHES);

        return hash_equals(hash_hmac('sha512', $sortedJson, $secret), $signature);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function request(string $method, string $path, array $data = []): Response
    {
        return Http::timeout(15)
            ->withHeaders(['x-api-key' => config('services.nowpayments.api_key')])
            ->asJson()
            ->{$method}(rtrim(config('services.nowpayments.base_url'), '/').$path, $data);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function sortRecursively(array $data): array
    {
        ksort($data);

        foreach ($data as $key => $value) {
            if (is_array($value)) {
                $data[$key] = $this->sortRecursively($value);
            }
        }

        return $data;
    }
}
