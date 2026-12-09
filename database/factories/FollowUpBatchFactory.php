<?php

namespace Database\Factories;

use App\Enums\FollowUpBatchStatus;
use App\Models\FollowUpBatch;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Auth;

/**
 * @extends Factory<FollowUpBatch>
 */
class FollowUpBatchFactory extends Factory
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
            'status' => FollowUpBatchStatus::RUNNING,
            'delay_min_seconds' => 30,
            'delay_max_seconds' => 90,
        ];
    }
}
