
<?php

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use App\Models\User;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $email = env('ADMIN_EMAILS');
        $password = env('ADMIN_PASSWORD');

        // if (!$email || !$password) {
        //     throw new \RuntimeException(
        //         'ADMIN_EMAILS et ADMIN_PASSWORD sont obligatoires.'
        //     );
        // }

        User::updateOrCreate(
            ['email' => $email],
            [
                'name' => env('ADMIN_NAME', 'Abdou lahi diallo'),
                'password' => Hash::make($password),
            ]
        );
    }
}
