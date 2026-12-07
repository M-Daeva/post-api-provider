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
