<?php

namespace Database\Factories;

use App\Models\CompanyKnowledge;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Auth;

/**
 * The default is the written text; use pdf() for a document.
 *
 * @extends Factory<CompanyKnowledge>
 */
class CompanyKnowledgeFactory extends Factory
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
            'file_name' => null,
            'content' => $this->faker->paragraph(),
        ];
    }

    public function pdf(): static
    {
        return $this->state(fn (): array => [
            'file_name' => $this->faker->word().'.pdf',
        ]);
    }
}
