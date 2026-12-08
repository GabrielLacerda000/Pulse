<?php

namespace Database\Factories;

use App\Models\OptOut;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Auth;

/**
 * @extends Factory<OptOut>
 */
class OptOutFactory extends Factory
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
            'phone' => $this->faker->unique()->numerify('55829########'),
        ];
    }
}
