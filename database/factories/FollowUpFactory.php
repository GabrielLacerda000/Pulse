<?php

namespace Database\Factories;

use App\Enums\FollowUpStatus;
use App\Models\FollowUp;
use App\Models\FollowUpBatch;
use App\Models\Lead;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FollowUp>
 */
class FollowUpFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'follow_up_batch_id' => FollowUpBatch::factory(),
            'lead_id' => Lead::factory(),
            'company_name' => $this->faker->company(),
            // The Lead's number, as a send to any other is skipped.
            'phone' => fn (array $attributes): string => Lead::withoutGlobalScopes()->whereKey($attributes['lead_id'])->first()->whatsapp_phone
                ?? $this->faker->numerify('55##9########'),
            'step' => 0,
            'due_on' => today(),
            'content' => $this->faker->sentence(),
            'status' => FollowUpStatus::PENDING,
        ];
    }
}
