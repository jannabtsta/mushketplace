<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;
use App\Models\User;

class AdminUserSeeder extends Seeder
{
    public function run()
    {
        $email = env('ADMIN_EMAIL', 'admin@example.com');
        $name = env('ADMIN_NAME', 'Admin');
        $password = env('ADMIN_PASSWORD', 'ChangeMe123!');

        // split name into first and last (fallbacks)
        $parts = preg_split('/\s+/', trim($name));
        $first = $parts[0] ?? 'Admin';
        $last = isset($parts[1]) ? $parts[1] : 'User';

            // split name into first and last for required columns
            $first = $name;
            $last = '';
            if (strpos($name, ' ') !== false) {
                [$first, $last] = explode(' ', $name, 2);
            }

            User::updateOrCreate(
                ['email' => $email],
                [
                    'name' => $name,
                    'first_name' => $first,
                    'last_name' => $last,
                    'email' => $email,
                    'password' => Hash::make($password),
                    // make the seeded user's role the literal 'superadmin'
                    'role' => 'superadmin',
                    'email_verified_at' => now(),
                ]
            );

        // ensure an entry exists in the admins table for tracking admin metadata
        DB::table('admins')->updateOrInsert(
            ['username' => $email],
            ['role_level' => 'superadmin', 'updated_at' => now(), 'created_at' => now()]
        );
    }
}
