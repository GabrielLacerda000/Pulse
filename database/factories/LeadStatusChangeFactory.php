<?php

namespace Database\Factories;

use App\Enums\LeadStatus;
use App\Models\Lead;
use App\Models\LeadStatusChange;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<LeadStatusChange>
 */
class LeadStatusChangeFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'lead_id' => Lead::factory(),
            'to_status' => LeadStatus::NEW,
            'changed_at' => now(),
        ];
    }
}
