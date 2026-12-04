<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Order matters here: AttendanceSeeder looks up the general users that
     * UserSeeder creates, so UserSeeder must run first.
     */
    public function run(): void
    {
        $this->call([
            UserSeeder::class,
            AttendanceSeeder::class,
        ]);
    }
}
