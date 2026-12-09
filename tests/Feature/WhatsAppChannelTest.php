<?php

use App\Models\User;
use App\Notifications\WelcomeNotification;
use App\Notifications\WhatsAppChannel;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use RuntimeException;

function enableWhatsAppDelivery(): void
{
    config()->set('services.whatsapp.enabled', true);
    config()->set('services.whatsapp.api_url', 'https://api.green-api.com');
    config()->set('services.whatsapp.id_instance', '1101000001');
    config()->set('services.whatsapp.api_token', 'test-token');
}

test('whatsapp channel sends the message through the green api gateway', function () {
    enableWhatsAppDelivery();

    Http::fake();

    $whatsappLog = Mockery::mock();
    $whatsappLog->shouldReceive('info')->once();

    Log::shouldReceive('channel')
        ->with('whatsapp')
        ->andReturn($whatsappLog);

    $user = User::factory()->create(['whatsapp_phone' => '+52 155 1234 5678']);
    $channel = app(WhatsAppChannel::class);

    $channel->send($user, new WelcomeNotification);

    Http::assertSent(fn ($request) => $request->url() === 'https://api.green-api.com/waInstance1101000001/sendMessage/test-token'
        && $request['chatId'] === '5215512345678@c.us'
        && str_contains((string) $request['message'], 'Welcome to the Posts API'));
});

test('welcome notification routes to whatsapp when enabled and the user has a phone', function () {
    enableWhatsAppDelivery();
    Notification::fake();

    $user = User::factory()->create(['whatsapp_phone' => '5215512345678']);
    $user->notify(new WelcomeNotification);

    Notification::assertSentTo($user, WelcomeNotification::class, function ($notification) use ($user) {
        return in_array(WhatsAppChannel::class, $notification->via($user), true)
            && str_contains($notification->toWhatsApp($user)->content(), 'Welcome to the Posts API');
    });
});

test('notifications stay mail-only when whatsapp delivery is disabled', function () {
    config()->set('services.whatsapp.enabled', false);
    Notification::fake();

    $user = User::factory()->create(['whatsapp_phone' => '5215512345678']);
    $user->notify(new WelcomeNotification);

    Notification::assertSentTo($user, WelcomeNotification::class, function ($notification) use ($user) {
        return $notification->via($user) === ['mail'];
    });
});

test('notifications stay mail-only when the user has no whatsapp phone', function () {
    enableWhatsAppDelivery();
    Notification::fake();

    $user = User::factory()->create();
    $user->notify(new WelcomeNotification);

    Notification::assertSentTo($user, WelcomeNotification::class, function ($notification) use ($user) {
        return $notification->via($user) === ['mail'];
    });
});

test('whatsapp channel skips sending when the notifiable has no phone', function () {
    enableWhatsAppDelivery();

    Http::fake();
    Log::spy();

    $user = User::factory()->create();
    $channel = app(WhatsAppChannel::class);

    $channel->send($user, new WelcomeNotification);

    Http::assertNothingSent();
    Log::shouldNotHaveReceived('channel');
});

test('green api errors abort the message send', function () {
    enableWhatsAppDelivery();

    Http::fake([
        'api.green-api.com/*' => Http::response(['message' => 'bad token'], 401),
    ]);

    $user = User::factory()->create(['whatsapp_phone' => '5215512345678']);
    $channel = app(WhatsAppChannel::class);

    expect(fn () => $channel->send($user, new WelcomeNotification))
        ->toThrow(RuntimeException::class);
});

test('green api connection failures are wrapped as runtime exceptions', function () {
    enableWhatsAppDelivery();

    Http::fake([
        'api.green-api.com/*' => Http::failedConnection(),
    ]);

    $user = User::factory()->create(['whatsapp_phone' => '5215512345678']);
    $channel = app(WhatsAppChannel::class);

    expect(fn () => $channel->send($user, new WelcomeNotification))
        ->toThrow(RuntimeException::class);
});
