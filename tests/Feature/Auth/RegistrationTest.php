<?php

test('registration screen can be rendered', function () {
    $response = $this->get('/register');

    $response->assertStatus(200);
});

test('registration screen offers google sign up when google is configured', function () {
    config()->set('services.google.client_id', 'test-client-id');

    $this->get('/register')
        ->assertOk()
        ->assertSee('Continue with Google')
        ->assertSee(route('google.redirect'));
});

test('new users can register', function () {
    $response = $this->post('/register', [
        'name' => 'Test User',
        'login' => 'testuser',
        'email' => 'test@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ]);

    $this->assertAuthenticated();
    $response->assertRedirect(route('dashboard', absolute: false));
});

test('new users can register with an optional whatsapp phone', function () {
    $response = $this->post('/register', [
        'name' => 'Test User',
        'login' => 'testuser',
        'email' => 'test@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
        'whatsapp_phone' => '+52 (155) 1234-5678',
    ]);

    $this->assertAuthenticated();
    $response->assertRedirect(route('dashboard', absolute: false));

    $this->assertDatabaseHas('users', [
        'email' => 'test@example.com',
        'whatsapp_phone' => '5215512345678',
    ]);
});

test('invalid whatsapp phone is rejected at registration', function () {
    $response = $this->post('/register', [
        'name' => 'Test User',
        'login' => 'testuser',
        'email' => 'test@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
        'whatsapp_phone' => '12345',
    ]);

    $this->assertGuest();
    $response->assertSessionHasErrors('whatsapp_phone');
    $this->assertDatabaseMissing('users', ['email' => 'test@example.com']);
});
