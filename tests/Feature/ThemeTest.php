<?php

use App\Models\User;

test('marketing pages default to the dark theme and expose the theme toggle', function (string $url) {
    $this->get($url)
        ->assertOk()
        ->assertSee('<html lang="en" class="dark">', false)
        ->assertSee("localStorage.getItem('theme')", false)
        ->assertSee('data-theme-toggle', false);
})->with([
    '/',
    '/pricing',
    '/docs',
]);

test('guest pages default to the dark theme and expose the theme toggle', function (string $url) {
    $this->get($url)
        ->assertOk()
        ->assertSee('<html lang="en" class="dark">', false)
        ->assertSee("localStorage.getItem('theme')", false)
        ->assertSee('data-theme-toggle', false);
})->with([
    '/login',
    '/register',
    '/forgot-password',
]);

test('the dashboard defaults to the dark theme and exposes the theme toggle', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get('/dashboard')
        ->assertOk()
        ->assertSee('<html lang="en" class="dark">', false)
        ->assertSee("localStorage.getItem('theme')", false)
        ->assertSee('data-theme-toggle', false);
});
