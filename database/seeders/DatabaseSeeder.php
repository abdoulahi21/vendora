<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $email = config('platform.admin_emails.0');

        if (! is_string($email) || $email === '') {
            throw new RuntimeException('Set PLATFORM_ADMIN_EMAILS before seeding the platform admin.');
        }

        if (User::query()->where('email', $email)->exists()) {
            return;
        }

        $password = config('platform.admin_seed_password');

        if (! is_string($password) || $password === '') {
            throw new RuntimeException('Set ADMIN_PASSWORD before creating the platform admin.');
        }

        User::query()->firstOrCreate(
            ['email' => $email],
            [
                'name' => config('platform.admin_seed_name', 'Admin plateforme'),
                'email_verified_at' => now(),
                'password' => $password,
            ],
        );
    }
}
