<?php

use App\Enums\PaymentMethod;
use App\Enums\PaymentProvider;
use App\Enums\PaymentStatus;
use App\Models\AccessGrant;
use App\Models\Payment;
use App\Models\User;
use App\Notifications\PaymentReceivedNotification;
use App\Services\AccessGrantService;
use App\Services\NowPaymentsGateway;
use App\Services\StripeGateway;
use Illuminate\Support\Facades\Notification;

function signedIpHeader(array $payload, string $secret): string
{
    ksort($payload);

    return hash_hmac('sha512', json_encode($payload, JSON_UNESCAPED_SLASHES), $secret);
}

test('card checkout creates a pending payment and redirects to stripe', function () {
    $user = User::factory()->create();

    $this->mock(StripeGateway::class, function ($mock) {
        $mock->shouldReceive('isConfigured')->once()->andReturnTrue();
        $mock->shouldReceive('createCheckoutSession')
            ->once()
            ->andReturn('https://checkout.stripe.com/c/pay/cs_test_123');
    });

    $response = $this->actingAs($user)->post(route('payments.card', ['plan' => 'monthly']));

    $response->assertRedirect('https://checkout.stripe.com/c/pay/cs_test_123');

    $this->assertDatabaseHas('payments', [
        'user_id' => $user->id,
        'provider' => 'stripe',
        'method' => 'card',
        'plan' => 'monthly',
        'status' => 'pending',
    ]);
});

test('card checkout returns an error when stripe is not configured', function () {
    $user = User::factory()->create();

    $this->mock(StripeGateway::class, function ($mock) {
        $mock->shouldReceive('isConfigured')->once()->andReturnFalse();
    });

    $response = $this->actingAs($user)
        ->from(route('pricing'))
        ->post(route('payments.card', ['plan' => 'monthly']));

    $response->assertRedirect(route('pricing'));
    $response->assertSessionHasErrors('payment');
});

test('crypto checkout creates an invoice and stores the payment details', function () {
    $user = User::factory()->create();

    $this->mock(NowPaymentsGateway::class, function ($mock) {
        $mock->shouldReceive('isConfigured')->once()->andReturnTrue();
        $mock->shouldReceive('createInvoice')->once()->andReturn([
            'id' => 'inv-1',
            'payment_id' => 'pay-1',
            'pay_address' => 'SOL:addr123',
            'pay_amount' => 0.05,
            'pay_currency' => 'usdcsol',
        ]);
    });

    $response = $this->actingAs($user)->post(route('payments.crypto', ['plan' => 'yearly']), [
        'pay_currency' => 'usdcsol',
    ]);

    $payment = Payment::where('user_id', $user->id)->first();

    $response->assertRedirect(route('payments.show', $payment));

    expect($payment->provider)->toBe(PaymentProvider::NowPayments);
    expect($payment->method)->toBe(PaymentMethod::Crypto);
    expect($payment->provider_ref)->toBe('inv-1');
    expect($payment->provider_data['pay_address'])->toBe('SOL:addr123');
    expect($payment->provider_data['pay_currency'])->toBe('usdcsol');
});

test('crypto checkout rejects an unsupported currency', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->post(route('payments.crypto', ['plan' => 'monthly']), [
        'pay_currency' => 'btc',
    ]);

    $response->assertSessionHasErrors('pay_currency');
});

test('checkout returns 404 for an unknown plan', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->post(route('payments.card', ['plan' => 'weekly']))
        ->assertNotFound();
});

test('a stripe checkout session completed webhook marks the payment paid and grants the plan', function () {
    Notification::fake();

    config([
        'services.stripe.secret' => 'sk_test',
        'services.stripe.key' => 'pk_test',
        'services.stripe.webhook_secret' => 'whsec_test',
    ]);

    $user = User::factory()->create();
    $payment = Payment::factory()->create([
        'user_id' => $user->id,
        'plan' => 'monthly',
        'status' => 'pending',
        'provider_ref' => null,
    ]);

    $payload = json_encode([
        'id' => 'evt_1',
        'object' => 'event',
        'type' => 'checkout.session.completed',
        'data' => [
            'object' => [
                'id' => 'cs_test_123',
                'object' => 'checkout.session',
                'client_reference_id' => (string) $payment->id,
                'payment_status' => 'paid',
            ],
        ],
    ]);

    $timestamp = time();
    $signature = hash_hmac('sha256', "{$timestamp}.{$payload}", 'whsec_test');
    $server = ['HTTP_STRIPE_SIGNATURE' => "t={$timestamp},v1={$signature}"];

    $response = $this->call('POST', '/webhooks/stripe', [], [], [], $server, $payload);

    $response->assertOk();

    expect($payment->fresh()->status)->toBe(PaymentStatus::Paid);
    expect($payment->fresh()->provider_ref)->toBe('cs_test_123');
    expect($user->grants()->count())->toBe(1);
    expect($user->fresh()->hasActivePaidPeriod())->toBeTrue();

    Notification::assertSentTo($user, PaymentReceivedNotification::class);
});

test('a repeated paid webhook does not create a second grant or email', function () {
    Notification::fake();

    config([
        'services.stripe.secret' => 'sk_test',
        'services.stripe.key' => 'pk_test',
        'services.stripe.webhook_secret' => 'whsec_test',
    ]);

    $user = User::factory()->create();
    $payment = Payment::factory()->create([
        'user_id' => $user->id,
        'plan' => 'monthly',
        'status' => 'pending',
    ]);

    $payload = json_encode([
        'id' => 'evt_1',
        'object' => 'event',
        'type' => 'checkout.session.completed',
        'data' => [
            'object' => [
                'id' => 'cs_test_123',
                'object' => 'checkout.session',
                'client_reference_id' => (string) $payment->id,
                'payment_status' => 'paid',
            ],
        ],
    ]);

    $timestamp = time();
    $signature = hash_hmac('sha256', "{$timestamp}.{$payload}", 'whsec_test');
    $server = ['HTTP_STRIPE_SIGNATURE' => "t={$timestamp},v1={$signature}"];

    $this->call('POST', '/webhooks/stripe', [], [], [], $server, $payload);
    $this->call('POST', '/webhooks/stripe', [], [], [], $server, $payload);

    expect($user->grants()->count())->toBe(1);
    Notification::assertSentToTimes($user, PaymentReceivedNotification::class, 1);
});

test('a stripe webhook with an invalid signature is rejected with 401', function () {
    config([
        'services.stripe.secret' => 'sk_test',
        'services.stripe.key' => 'pk_test',
        'services.stripe.webhook_secret' => 'whsec_test',
    ]);

    $this->postJson('/webhooks/stripe', ['type' => 'checkout.session.completed'], [
        'Stripe-Signature' => 't=1,v1=invalid',
    ])->assertStatus(401);
});

test('an expired stripe session marks the payment expired without a grant', function () {
    config([
        'services.stripe.secret' => 'sk_test',
        'services.stripe.key' => 'pk_test',
        'services.stripe.webhook_secret' => 'whsec_test',
    ]);

    $user = User::factory()->create();
    $payment = Payment::factory()->create(['user_id' => $user->id, 'plan' => 'monthly', 'status' => 'pending']);

    $payload = json_encode([
        'id' => 'evt_2',
        'object' => 'event',
        'type' => 'checkout.session.expired',
        'data' => [
            'object' => [
                'id' => 'cs_test_456',
                'object' => 'checkout.session',
                'client_reference_id' => (string) $payment->id,
            ],
        ],
    ]);

    $timestamp = time();
    $signature = hash_hmac('sha256', "{$timestamp}.{$payload}", 'whsec_test');

    $this->call('POST', '/webhooks/stripe', [], [], [], ['HTTP_STRIPE_SIGNATURE' => "t={$timestamp},v1={$signature}"], $payload);

    expect($payment->fresh()->status)->toBe(PaymentStatus::Expired);
    expect($user->grants()->count())->toBe(0);
});

test('a nowpayments ipn with finished status marks the payment paid and grants the plan', function () {
    Notification::fake();

    config([
        'services.nowpayments.api_key' => 'np-key',
        'services.nowpayments.ipn_secret' => 'ipn-secret',
    ]);

    $user = User::factory()->create();
    $payment = Payment::factory()->crypto()->create([
        'user_id' => $user->id,
        'plan' => 'yearly',
        'status' => 'pending',
        'provider_ref' => 'inv-1',
    ]);

    $payload = [
        'payment_id' => 'pay-1',
        'invoice_id' => 'inv-1',
        'order_id' => (string) $payment->id,
        'payment_status' => 'finished',
        'pay_currency' => 'usdcsol',
    ];

    $response = $this->postJson('/webhooks/nowpayments', $payload, [
        'x-nowpayments-sig' => signedIpHeader($payload, 'ipn-secret'),
    ]);

    $response->assertOk();

    expect($payment->fresh()->status)->toBe(PaymentStatus::Paid);
    expect($user->fresh()->hasActivePaidPeriod())->toBeTrue();

    Notification::assertSentTo($user, PaymentReceivedNotification::class);
});

test('a nowpayments ipn with invalid signature is rejected with 401', function () {
    config([
        'services.nowpayments.api_key' => 'np-key',
        'services.nowpayments.ipn_secret' => 'ipn-secret',
    ]);

    $this->postJson('/webhooks/nowpayments', ['payment_status' => 'finished'], [
        'x-nowpayments-sig' => 'invalid',
    ])->assertStatus(401);
});

test('a nowpayments ipn with failed status marks the payment failed without a grant', function () {
    config([
        'services.nowpayments.api_key' => 'np-key',
        'services.nowpayments.ipn_secret' => 'ipn-secret',
    ]);

    $user = User::factory()->create();
    $payment = Payment::factory()->crypto()->create([
        'user_id' => $user->id,
        'status' => 'pending',
        'provider_ref' => 'inv-1',
    ]);

    $payload = [
        'payment_id' => 'pay-1',
        'invoice_id' => 'inv-1',
        'order_id' => (string) $payment->id,
        'payment_status' => 'failed',
    ];

    $this->postJson('/webhooks/nowpayments', $payload, [
        'x-nowpayments-sig' => signedIpHeader($payload, 'ipn-secret'),
    ])->assertOk();

    expect($payment->fresh()->status)->toBe(PaymentStatus::Failed);
    expect($user->grants()->count())->toBe(0);
});

test('a new payment extends an existing active paid period', function () {
    $this->freezeTime();

    $user = User::factory()->create();
    $existingGrant = AccessGrant::factory()->create([
        'user_id' => $user->id,
        'plan' => 'monthly',
        'expires_at' => now()->addDays(5),
    ]);

    $payment = Payment::factory()->create([
        'user_id' => $user->id,
        'plan' => 'yearly',
        'status' => 'pending',
    ]);

    $grant = app(AccessGrantService::class)->grant($payment);

    expect($grant->starts_at->equalTo($existingGrant->expires_at))->toBeTrue();
    expect($grant->expires_at->equalTo($existingGrant->expires_at->copy()->addDays(365)))->toBeTrue();
});

test('the stripe return marks a paid session as paid and redirects to the dashboard', function () {
    $user = User::factory()->create();
    $payment = Payment::factory()->create([
        'user_id' => $user->id,
        'plan' => 'monthly',
        'status' => 'pending',
        'provider_ref' => null,
    ]);

    $this->mock(StripeGateway::class, function ($mock) {
        $mock->shouldReceive('isConfigured')->once()->andReturnTrue();
        $mock->shouldReceive('retrieveSession')->once()->andReturn([
            'id' => 'cs_test_123',
            'payment_status' => 'paid',
            'status' => 'complete',
        ]);
    });

    $response = $this->actingAs($user)->get(route('payments.stripe.return', $payment).'?session_id=cs_test_123');

    $response->assertRedirect(route('dashboard'));

    expect($payment->fresh()->status)->toBe(PaymentStatus::Paid);
    expect($payment->fresh()->provider_ref)->toBe('cs_test_123');
    expect($user->fresh()->hasActivePaidPeriod())->toBeTrue();
});

test('the payment page is only visible to its owner', function () {
    $owner = User::factory()->create();
    $payment = Payment::factory()->create(['user_id' => $owner->id]);

    $stranger = User::factory()->create();

    $this->actingAs($stranger)->get(route('payments.show', $payment))->assertNotFound();
});
