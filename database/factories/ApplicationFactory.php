<?php

namespace Database\Factories;

use App\Models\Application;
use App\Models\AttendanceRecord;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Application>
 */
class ApplicationFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'attendance_record_id' => AttendanceRecord::factory(),
            'user_id' => User::factory(),
            'status' => Application::STATUS_PENDING,
            'requested_clock_in' => '09:00:00',
            'requested_clock_out' => '18:00:00',
            'requested_comment' => fake()->sentence(),
            'approved_at' => null,
        ];
    }

    public function approved(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => Application::STATUS_APPROVED,
            'approved_at' => now(),
        ]);
    }
}
