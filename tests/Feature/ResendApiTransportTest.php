<?php

use App\Models\User;
use App\Notifications\WelcomeNotification;
use Illuminate\Support\Facades\Http;
use Symfony\Component\Mailer\Exception\TransportException;

beforeEach(function () {
    config()->set('mail.default', 'resend-api');
});

test('dev mail transport sends through the resend api and mirrors to mailpit', function () {
    config()->set('mail.mailers.resend-api.key', 're_test_key');

    Http::fake();

    $user = User::factory()->create();
    $user->notify(new WelcomeNotification);

    Http::assertSent(fn ($request) => $request->url() === 'https://api.resend.com/emails'
        && $request->hasHeader('Authorization', 'Bearer re_test_key')
        && $request->hasHeader('Idempotency-Key')
        && $request['to'] === [$user->email]
        && str_contains((string) $request['subject'], 'Welcome'));

    Http::assertSent(fn ($request) => $request->url() === 'http://127.0.0.1:8025/api/v1/send'
        && $request['To'][0]['Email'] === $user->email
        && str_contains((string) $request['Subject'], 'Welcome'));
});

test('dev mail transport only mirrors to mailpit when no resend key is configured', function () {
    config()->set('mail.mailers.resend-api.key', '');

    Http::fake();

    $user = User::factory()->create();
    $user->notify(new WelcomeNotification);

    Http::assertSentCount(1);
    Http::assertSent(fn ($request) => $request->url() === 'http://127.0.0.1:8025/api/v1/send'
        && $request['To'][0]['Email'] === $user->email);
});

test('resend api errors abort the message send', function () {
    config()->set('mail.mailers.resend-api.key', 're_test_key');

    Http::fake([
        '127.0.0.1:8025/*' => Http::response(),
        'api.resend.com/*' => Http::response(['message' => 'unauthorized'], 401),
    ]);

    $user = User::factory()->create();

    expect(fn () => $user->notify(new WelcomeNotification))
        ->toThrow(TransportException::class);
});

test('connection failures are wrapped as transport exceptions', function () {
    config()->set('mail.mailers.resend-api.key', 're_test_key');

    Http::fake([
        '127.0.0.1:8025/*' => Http::response(),
        'api.resend.com/*' => Http::failedConnection(),
    ]);

    $user = User::factory()->create();

    expect(fn () => $user->notify(new WelcomeNotification))
        ->toThrow(TransportException::class);
});

test('mailpit mirror failure does not abort resend delivery', function () {
    config()->set('mail.mailers.resend-api.key', 're_test_key');

    Http::fake([
        '127.0.0.1:8025/*' => Http::failedConnection(),
        'api.resend.com/*' => Http::response(['id' => 'em_test_123']),
    ]);

    $user = User::factory()->create();
    $user->notify(new WelcomeNotification);

    Http::assertSent(fn ($request) => $request->url() === 'https://api.resend.com/emails'
        && $request['to'] === [$user->email]
        && str_contains((string) $request['subject'], 'Welcome'));
});

test('mailpit mirror failure is skipped when no resend key is configured', function () {
    config()->set('mail.mailers.resend-api.key', '');

    Http::fake([
        '127.0.0.1:8025/*' => Http::failedConnection(),
    ]);

    $user = User::factory()->create();

    expect(fn () => $user->notify(new WelcomeNotification))
        ->not->toThrow(TransportException::class);
});
