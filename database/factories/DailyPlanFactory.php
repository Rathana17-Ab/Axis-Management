<?php

namespace Database\Factories;

use App\Enums\TelegramDeliveryStatus;
use App\Models\DailyPlan;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DailyPlan>
 */
class DailyPlanFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'plan_date' => fake()->unique()->dateTimeBetween('-1 year', '+1 year')->format('Y-m-d'),
            'created_by_id' => User::factory()->leader(),
            'telegram_status' => null,
            'telegram_message_id' => null,
            'telegram_error' => null,
            'telegram_sent_at' => null,
        ];
    }

    /**
     * A plan already posted to the Telegram group.
     */
    public function sent(int $messageId = 501): static
    {
        return $this->state(fn (array $attributes): array => [
            'telegram_status' => TelegramDeliveryStatus::Sent,
            'telegram_message_id' => $messageId,
            'telegram_sent_at' => now(),
        ]);
    }
}
