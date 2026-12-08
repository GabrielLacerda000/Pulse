<?php

namespace Database\Factories;

use App\Enums\MessageDirection;
use App\Enums\MessageType;
use App\Models\Conversation;
use App\Models\Message;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Message>
 */
class MessageFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'conversation_id' => Conversation::factory(),
            'whatsapp_message_id' => $this->faker->unique()->uuid(),
            'direction' => MessageDirection::INBOUND,
            'type' => MessageType::TEXT,
            'content' => $this->faker->sentence(),
            'sent_at' => now(),
        ];
    }
}
