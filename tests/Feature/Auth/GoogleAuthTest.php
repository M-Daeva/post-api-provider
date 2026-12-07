<?php

use App\Models\User;
use App\Notifications\WelcomeNotification;
use Illuminate\Support\Facades\Notification;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as GoogleUser;

test('google redirect sends the user to google', function () {
    Socialite::fake('google');

    $response = $this->get(route('google.redirect'));

    $response->assertRedirectContains('socialite.fake');
});

test('first google sign in registers the user without a password and sends a welcome email', function () {
    Notification::fake();

    Socialite::fake('google', GoogleUser::fake([
        'id' => 'g-123',
        'name' => 'Jane Doe',
        'nickname' => 'jane',
        'email' => 'jane@example.com',
    ]));

    $response = $this->get(route('google.callback'));

    $this->assertAuthenticated();
    $response->assertRedirect(route('dashboard', absolute: false));

    $this->assertDatabaseHas('users', [
        'email' => 'jane@example.com',
        'google_id' => 'g-123',
        'login' => 'jane',
    ]);

    $user = User::where('email', 'jane@example.com')->first();

    expect($user->password)->toBeNull()
        ->and($user->email_verified_at)->not->toBeNull();

    Notification::assertSentTo($user, WelcomeNotification::class);
});

test('google sign in links the google id to an existing account with the same email', function () {
    Notification::fake();

    $user = User::factory()->create(['email' => 'jane@example.com']);

    Socialite::fake('google', GoogleUser::fake([
        'id' => 'g-123',
        'name' => 'Jane Doe',
        'email' => 'jane@example.com',
    ]));

    $response = $this->get(route('google.callback'));

    $this->assertAuthenticated();
    $response->assertRedirect(route('dashboard', absolute: false));

    expect($user->fresh()->google_id)->toBe('g-123');

    Notification::assertNothingSent();
});

test('google callback redirects to login with an error when the provider is not configured', function () {
    $response = $this->get(route('google.callback'));

    $this->assertGuest();
    $response->assertRedirect(route('login'));
    $response->assertSessionHasErrors('google');
});
