<?php

use App\Models\User;

test('user:create creates an account that can log in', function () {
    $this->artisan('user:create')
        ->expectsQuestion('Name', 'Maria Silva')
        ->expectsQuestion('E-mail', 'maria@example.com')
        ->expectsQuestion('Password', 'secret-password')
        ->expectsQuestion('Confirm password', 'secret-password')
        ->expectsOutputToContain('PULSE_WPP_OWNER_ID')
        ->assertSuccessful();

    $this->post(route('login.store'), ['email' => 'maria@example.com', 'password' => 'secret-password']);

    $this->assertAuthenticatedAs(User::sole());
});

test('user:create refuses invalid data and creates nothing', function () {
    User::factory()->create(['email' => 'maria@example.com']);

    $this->artisan('user:create')
        ->expectsQuestion('Name', 'Maria Silva')
        ->expectsQuestion('E-mail', 'Maria@Example.com')
        ->expectsQuestion('Password', 'secret-password')
        ->expectsQuestion('Confirm password', 'another-password')
        ->assertFailed();

    expect(User::count())->toBe(1);
});
