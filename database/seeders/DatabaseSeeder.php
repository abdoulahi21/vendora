<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use RuntimeException;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call(SubscriptionPlanSeeder::class);

        $adminEmail = config('platform.admin_emails.0');

        if (! is_string($adminEmail) || $adminEmail === '') {
            throw new RuntimeException('Set PLATFORM_ADMIN_EMAILS before seeding the database.');
        }

        $temporaryPassword = Str::password(32);
        $admin = User::query()->firstOrCreate(
            ['email' => $adminEmail],
            [
                'name' => 'Admin plateforme',
                'email_verified_at' => now(),
                'password' => $temporaryPassword,
            ],
        );

        if ($admin->wasRecentlyCreated) {
            $this->command?->warn("Mot de passe initial de {$adminEmail} (affiché une seule fois) :");
            $this->command?->line($temporaryPassword);
        }
    }
}
