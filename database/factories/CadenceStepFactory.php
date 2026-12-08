<?php

namespace Database\Factories;

use App\Models\CadenceStep;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Auth;

/**
 * @extends Factory<CadenceStep>
 */
class CadenceStepFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => fn (): int => (int) (Auth::id() ?? User::factory()->create()->id),
            'day' => $this->faker->unique()->numberBetween(2, 365),
            'content' => $this->faker->sentence(),
        ];
    }
}
