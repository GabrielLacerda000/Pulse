<?php

namespace Database\Factories;

use App\Enums\CadenceStatus;
use App\Models\Lead;
use App\Models\LeadCadence;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<LeadCadence>
 */
class LeadCadenceFactory extends Factory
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
            'status' => CadenceStatus::ACTIVE,
            'first_contact_at' => now(),
            'last_contact_at' => now(),
            'step_anchor_on' => today(),
            'next_follow_up_on' => today()->addWeekday(),
        ];
    }
}
