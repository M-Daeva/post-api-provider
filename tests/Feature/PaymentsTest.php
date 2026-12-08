<?php

use App\Enums\PaymentMethod;
use App\Enums\PaymentProvider;
use App\Enums\PaymentStatus;
use App\Models\AccessGrant;
use App\Models\Payment;
use App\Models\User;
use App\Notifications\PaymentReceivedNotification;
use App\Services\AccessGrantService;
use App\Services\OnchainGateway;
use App\Services\StripeGateway;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;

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

test('crypto checkout creates a pending onchain payment with the wallet address', function () {
    config([
        'services.onchain.pay_currencies.usdcsol.address' => 'SOL:addr123',
        'services.onchain.rpc.solana' => ['https://solana.rpc.test'],
    ]);

    Http::preventStrayRequests();
    Http::fake([
        'https://solana.rpc.test' => fn (Request $request) => match ($request->data()['method']) {
            'getTokenAccountsByOwner' => Http::response(['result' => ['value' => [['pubkey' => 'ATA123']]]]),
            'getTokenAccountBalance' => Http::response(['result' => ['value' => ['uiAmountString' => '0.613438']]]),
            default => Http::response([], 500),
        },
    ]);

    $user = User::factory()->create();

    $response = $this->actingAs($user)->post(route('payments.crypto', ['plan' => 'yearly']), [
        'pay_currency' => 'usdcsol',
    ]);

    $payment = Payment::where('user_id', $user->id)->first();

    $response->assertRedirect(route('payments.show', $payment));

    expect($payment->provider)->toBe(PaymentProvider::Onchain);
    expect($payment->method)->toBe(PaymentMethod::Crypto);
    expect($payment->status)->toBe(PaymentStatus::Pending);
    expect($payment->provider_data['address'])->toBe('SOL:addr123');
    expect($payment->provider_data['pay_currency'])->toBe('usdcsol');
    expect($payment->provider_data['balance_start'])->toBe('0.613438');
});

test('crypto checkout fails when no wallet address is configured for the currency', function () {
    config(['services.onchain.pay_currencies.usdcsol.address' => null]);

    $user = User::factory()->create();

    $this->actingAs($user)
        ->from(route('pricing'))
        ->post(route('payments.crypto', ['plan' => 'monthly']), [
            'pay_currency' => 'usdcsol',
        ])
        ->assertRedirect(route('pricing'))
        ->assertSessionHasErrors('payment');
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

test('the status endpoint confirms an onchain payment when a matching transfer is found', function () {
    Notification::fake();

    $user = User::factory()->create();
    $payment = Payment::factory()->crypto()->create([
        'user_id' => $user->id,
        'plan' => 'monthly',
        'status' => 'pending',
        'provider_data' => [
            'pay_currency' => 'usdcsol',
            'currency' => 'USDC',
            'network' => 'solana',
            'address' => 'SOLADDR123',
        ],
    ]);

    $this->mock(OnchainGateway::class, function ($mock) {
        $mock->shouldReceive('checkPayment')->once()->andReturn(['status' => 'paid', 'txid' => 'sig1']);
    });

    $this->actingAs($user)->get(route('payments.status', $payment))
        ->assertJson(['status' => 'paid', 'paid' => true]);

    expect($payment->fresh()->status)->toBe(PaymentStatus::Paid);
    expect($user->fresh()->hasActivePaidPeriod())->toBeTrue();

    Notification::assertSentTo($user, PaymentReceivedNotification::class);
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
