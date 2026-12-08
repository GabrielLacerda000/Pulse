<?php

use App\Models\AgentSetting;
use App\Models\User;
use Illuminate\Support\Facades\DB;

test('guests are redirected to login', function () {
    $this->get(route('agent.edit'))->assertRedirect(route('login'));
});

test('guests cannot change the agent settings', function () {
    $this->put(route('agent.update'), ['default_response_mode' => 'manual'])->assertRedirect(route('login'));

    $this->assertDatabaseCount('agent_settings', 0);
});

test('a new user sees the agent settings page with automatic as the default response mode', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('agent.edit'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('settings/Agent')
            ->where('settings.provider', null)
            ->where('settings.default_response_mode', 'automatic')
            ->where('hasApiKey', false));
});

test('the user edits the agent name, tone, extra instructions and default response mode', function () {
    $this->actingAs(User::factory()->create())
        ->put(route('agent.update'), [
            'name' => 'Bia',
            'tone' => 'Cordial e direto',
            'instructions' => 'Nunca prometa prazos.',
            'default_response_mode' => 'suggestion',
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('agent.edit'));

    $this->get(route('agent.edit'))->assertInertia(fn ($page) => $page
        ->where('settings.name', 'Bia')
        ->where('settings.tone', 'Cordial e direto')
        ->where('settings.instructions', 'Nunca prometa prazos.')
        ->where('settings.default_response_mode', 'suggestion'));
});

test('an unknown response mode is rejected', function () {
    $this->actingAs(User::factory()->create())
        ->put(route('agent.update'), ['default_response_mode' => 'sometimes'])
        ->assertSessionHasErrors('default_response_mode');
});

test('each user has their own agent settings', function () {
    $other = AgentSetting::factory()->create(['name' => 'Agente de outro usuário']);

    $this->actingAs(User::factory()->create())
        ->put(route('agent.update'), ['name' => 'Bia', 'default_response_mode' => 'manual']);

    $this->get(route('agent.edit'))->assertInertia(fn ($page) => $page
        ->where('settings.name', 'Bia')
        ->where('settings.provider', null)
        ->where('hasApiKey', false));

    $this->assertDatabaseHas('agent_settings', ['id' => $other->id, 'name' => 'Agente de outro usuário']);
});

test('the api key is stored encrypted and never sent back to the browser', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->put(route('agent.update'), [
            'provider' => 'anthropic',
            'model' => 'test-model',
            'api_key' => 'sk-secret-123',
            'default_response_mode' => 'automatic',
        ])
        ->assertSessionHasNoErrors();

    $stored = DB::table('agent_settings')->where('user_id', $user->id)->value('api_key');

    expect($stored)->not->toContain('sk-secret-123')
        ->and($user->agentSetting()->sole()->api_key)->toBe('sk-secret-123');

    $this->get(route('agent.edit'))
        ->assertDontSee('sk-secret-123')
        ->assertDontSee($stored)
        ->assertInertia(fn ($page) => $page
            ->where('settings.provider', 'anthropic')
            ->where('settings.model', 'test-model')
            ->missing('settings.api_key')
            ->where('hasApiKey', true));
});

test('the api key is not flashed to the session when validation fails', function () {
    $this->actingAs(User::factory()->create())
        ->put(route('agent.update'), ['provider' => 'anthropic', 'api_key' => 'sk-secret-123'])
        ->assertSessionHasErrors('model');

    expect(session()->getOldInput())->toHaveKey('provider')->not->toHaveKey('api_key');
});

test('a key is required to start using a provider', function () {
    $this->actingAs(User::factory()->create())
        ->put(route('agent.update'), ['provider' => 'openai', 'model' => 'test-model', 'default_response_mode' => 'automatic'])
        ->assertSessionHasErrors('api_key');
});

test('leaving the api key blank keeps the stored one', function () {
    $user = User::factory()->create();
    AgentSetting::factory()->for($user)->create(['api_key' => 'sk-kept']);

    $this->actingAs($user)
        ->put(route('agent.update'), [
            'provider' => 'anthropic',
            'model' => 'another-model',
            'api_key' => '',
            'default_response_mode' => 'automatic',
        ])
        ->assertSessionHasNoErrors();

    expect($user->agentSetting()->sole())
        ->model->toBe('another-model')
        ->api_key->toBe('sk-kept');
});

test('changing the provider requires its own api key', function () {
    $user = User::factory()->create();
    AgentSetting::factory()->for($user)->create(['api_key' => 'sk-anthropic']);

    $this->actingAs($user)
        ->put(route('agent.update'), ['provider' => 'openai', 'model' => 'test-model', 'default_response_mode' => 'automatic'])
        ->assertSessionHasErrors('api_key');

    expect($user->agentSetting()->sole()->api_key)->toBe('sk-anthropic');
});

test('a provider that needs no key drops the key of the previous provider', function () {
    $user = User::factory()->create();
    AgentSetting::factory()->for($user)->create(['api_key' => 'sk-anthropic']);

    $this->actingAs($user)
        ->put(route('agent.update'), ['provider' => 'ollama', 'model' => 'test-model', 'default_response_mode' => 'automatic'])
        ->assertSessionHasNoErrors();

    expect($user->agentSetting()->sole()->api_key)->toBeNull();
});

test('an unsupported provider is rejected', function () {
    $this->actingAs(User::factory()->create())
        ->put(route('agent.update'), [
            'provider' => 'acme',
            'model' => 'test-model',
            'api_key' => 'sk-secret',
            'default_response_mode' => 'automatic',
        ])
        ->assertSessionHasErrors('provider');
});

test('the user sets how long the agent waits before replying', function () {
    $this->actingAs(User::factory()->create());

    $this->get(route('agent.edit'))
        ->assertInertia(fn ($page) => $page->where('settings.reply_delay_seconds', 15));

    $this->put(route('agent.update'), ['default_response_mode' => 'automatic', 'reply_delay_seconds' => 30])
        ->assertSessionHasNoErrors();

    $this->get(route('agent.edit'))
        ->assertInertia(fn ($page) => $page->where('settings.reply_delay_seconds', 30));

    $this->put(route('agent.update'), ['default_response_mode' => 'automatic', 'reply_delay_seconds' => 301])
        ->assertSessionHasErrors('reply_delay_seconds');
});
