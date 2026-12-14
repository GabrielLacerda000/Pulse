<?php

use App\Models\User;

test('nobody can open the registration screen', function () {
    $this->get('/register')->assertNotFound();
});

test('nobody can register over HTTP', function () {
    $response = $this->post('/register', [
        'name' => 'Test User',
        'email' => 'test@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ]);

    $response->assertNotFound();
    $this->assertGuest();
    expect(User::count())->toBe(0);
});
