
<?php

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use App\Models\User;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $email = env('PLATFORM_ADMIN_EMAILS');
        $password = env('PLATFORM_ADMIN_PASSWORD');

        if (!$email || !$password) {
            throw new \RuntimeException(
                'PLATFORM_ADMIN_EMAILS et PLATFORM_ADMIN_PASSWORD sont obligatoires.'
            );
        }

        User::updateOrCreate(
            ['email' => $email],
            [
                'name' => env('PLATFORM_ADMIN_NAME', 'Administrateur'),
                'password' => Hash::make($password),
            ]
        );
    }
}
