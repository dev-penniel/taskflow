<?php

namespace Database\Factories;

use App\Models\Board;
use App\Models\DeadlineReminder;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DeadlineReminder>
 */
class DeadlineReminderFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'remindable_type' => Board::class,
            'remindable_id' => Board::factory(),
            'kind' => DeadlineReminder::KIND_UPCOMING,
            'due_date' => now()->addDays(3)->toDateString(),
            'sent_at' => null,
        ];
    }
}
