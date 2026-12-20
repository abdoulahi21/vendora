
<?php

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use App\Models\User;

class AdminSeeder extends Seeder
{
    public function run(): void
    {
        $email = env('PLATFORM_ADMIN_EMAILSL');
        $password = env('PLATFORM_ADMIN_PASSWORD');

        if (!$email || !$password) {
            throw new \RuntimeException(
                'ADMIN_EMAIL et ADMIN_PASSWORD sont obligatoires.'
            );
        }

        User::updateOrCreate(
            ['email' => $email],
            [
                'name' => env('ADMIN_NAME', 'Administrateur'),
                'password' => Hash::make($password),
            ]
        );
    }
}
