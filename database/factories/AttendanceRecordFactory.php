<?php

namespace Database\Factories;

use App\Models\AttendanceRecord;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AttendanceRecord>
 */
class AttendanceRecordFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'date' => fake()->dateTimeBetween('-6 months', 'now')->format('Y-m-d'),
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
            'comment' => null,
        ];
    }

    public function lateArrival(string $clockIn = '09:20:00'): static
    {
        return $this->state(fn (array $attributes) => ['clock_in' => $clockIn]);
    }

    public function earlyLeave(string $clockOut = '17:30:00'): static
    {
        return $this->state(fn (array $attributes) => ['clock_out' => $clockOut]);
    }

    public function longWork(string $clockOut = '20:30:00'): static
    {
        return $this->state(fn (array $attributes) => ['clock_out' => $clockOut]);
    }

    public function incomplete(): static
    {
        return $this->state(fn (array $attributes) => ['clock_out' => null]);
    }
}
