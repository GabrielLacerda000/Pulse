<?php

namespace Database\Factories;

use App\Enums\AiProvider;
use App\Models\AgentSetting;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Auth;

/**
 * @extends Factory<AgentSetting>
 */
class AgentSettingFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => fn () => Auth::id() ?? User::factory()->create()->id,
            'provider' => AiProvider::ANTHROPIC,
            'model' => 'test-model',
            'api_key' => 'test-api-key',
        ];
    }
}
