<?php

namespace Database\Factories;

use App\Models\MeetingNote;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MeetingNote>
 */
class MeetingNoteFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'title' => fake()->sentence(3),
            'meeting_date' => fake()->date(),
            'body' => "1- Update V2:\n\n• ".fake()->sentence(),
            'created_by_id' => User::factory()->leader(),
        ];
    }
}
