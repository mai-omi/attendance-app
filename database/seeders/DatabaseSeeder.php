<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database with dummy accounts for manual testing
     * (see README.md "ログイン用ダミーアカウント"). The factory's default
     * password is "password" for all of them.
     */
    public function run(): void
    {
        User::factory()->create([
            'name' => '管理者 太郎',
            'email' => 'admin@example.com',
            'role' => User::ROLE_ADMIN,
        ]);

        User::factory()->create([
            'name' => '一般 太郎',
            'email' => 'user1@example.com',
            'role' => User::ROLE_GENERAL,
        ]);

        User::factory()->create([
            'name' => '一般 花子',
            'email' => 'user2@example.com',
            'role' => User::ROLE_GENERAL,
        ]);
    }
}
