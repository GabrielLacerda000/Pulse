<?php

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Notification;

test('validation errors are in Portuguese with readable field names', function () {
    $this->actingAs(User::factory()->create());

    $this->post(route('leads.store'), [])
        ->assertSessionHasErrors(['company_name' => 'O campo nome da empresa é obrigatório.']);
});

test('failed logins are explained in Portuguese', function () {
    $user = User::factory()->create();

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'wrong-password'])
        ->assertSessionHasErrors(['email' => 'E-mail ou senha incorretos.']);
});

test('the password reset link status and e-mail are in Portuguese', function () {
    Notification::fake();
    $user = User::factory()->create();

    $this->post(route('password.email'), ['email' => $user->email])
        ->assertSessionHas('status', 'Enviamos o link de redefinição de senha para o seu e-mail.');

    Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use ($user) {
        expect($notification->toMail($user)->subject)->toBe('Redefina sua senha');

        return true;
    });
});

test('success notices are in Portuguese', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->patch(route('profile.update'), ['name' => 'Ana', 'email' => $user->email])
        ->assertInertiaFlash('toast.message', 'Perfil atualizado.');
});

test('relative dates are in Portuguese', function () {
    expect(now()->subDays(2)->diffForHumans())->toBe('há 2 dias');
});

test('every framework message has a Portuguese translation', function (string $file) {
    $english = require base_path("vendor/laravel/framework/src/Illuminate/Translation/lang/en/{$file}.php");
    $portuguese = require lang_path("pt_BR/{$file}.php");

    $keys = fn (array $lines): array => array_keys(Arr::dot(Arr::except($lines, ['custom', 'attributes'])));

    expect(array_diff($keys($english), $keys($portuguese)))->toBeEmpty();
})->with(['auth', 'passwords', 'validation']);

test('the page shown when attempts run out is in Portuguese', function () {
    $user = User::factory()->create();
    $attempt = fn () => $this->post(route('login.store'), ['email' => $user->email, 'password' => 'wrong-password']);

    foreach (range(1, 5) as $ignored) {
        $attempt();
    }

    $attempt()
        ->assertTooManyRequests()
        ->assertSee('Muitas tentativas. Aguarde um pouco e tente de novo.');
});
