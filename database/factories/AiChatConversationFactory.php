<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\AiChatConversation;
use App\Models\Enrollment;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<AiChatConversation> */
class AiChatConversationFactory extends Factory
{
    protected $model = AiChatConversation::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory()->student()->inProgress(),
            'enrollment_id' => fn (array $attributes) => Enrollment::factory()->create([
                'user_id' => $attributes['user_id'],
            ])->id,
            'section_id' => null,
            'title' => fake()->sentence(4),
            'title_source' => 'manual',
            'title_generated_at' => null,
            'last_message_at' => now(),
        ];
    }
}
